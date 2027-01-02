<?php

namespace App\Services;

use App\Enums\RegulationStatus;
use App\Exports\PermissionLettersExport;
use App\Models\FormalInstitution;
use App\Models\PermissionLetter;
use App\Models\SantriPermission;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PermissionLetterService
{
    public function verificationUrl(PermissionLetter $letter): string
    {
        return route('permission-letters.verify', ['token' => $letter->verification_token]);
    }

    /**
     * Menerbitkan surat izin baru dengan signature yang cocok dengan
     * PermissionLetterForm & SantriPermissionService.
     * Ketika $status = true, seluruh surat aktif sebelumnya untuk perizinan
     * yang sama otomatis dinonaktifkan sebelum surat baru dibuat.
     *
     * @throws ValidationException
     */
    public function issueLetter(
        SantriPermission $permission,
        FormalInstitution $institution,
        ?string $effectiveDate = null,
        bool $status = true,
    ): PermissionLetter {
        return DB::transaction(function () use (
            $permission,
            $institution,
            $effectiveDate,
            $status,
        ): PermissionLetter {
            // 1. Kunci baris perizinan induk agar request paralel diproses berurutan
            $lockedPermission = SantriPermission::query()
                ->whereKey($permission->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $resolvedDate = $effectiveDate
                ? CarbonImmutable::parse($effectiveDate)->toDateString()
                : CarbonImmutable::today()->toDateString();

            if ($status) {
                $this->ensurePermissionIsEligible($lockedPermission, effectiveDate: $resolvedDate);

                // 2. Kunci & nonaktifkan semua surat aktif sebelumnya
                $activeIds = PermissionLetter::query()
                    ->where('santri_permission_id', $lockedPermission->getKey())
                    ->where('status', true)
                    ->lockForUpdate()
                    ->pluck('id');

                if ($activeIds->isNotEmpty()) {
                    PermissionLetter::query()
                        ->whereIn('id', $activeIds)
                        ->update(['status' => false]);
                }
            }

            $letter = PermissionLetter::query()->create([
                'santri_permission_id' => $lockedPermission->getKey(),
                'formal_institution_id' => $institution->getKey(),
                'effective_date' => $resolvedDate,
                'verification_token' => $this->generateUniqueToken(),
                'status' => $status,
                'print_count' => 0,
            ]);

            return $letter->fresh(['permission', 'formalInstitution']) ?? $letter;
        }, attempts: 3);
    }

    /**
     * Memperbarui surat izin dari modal edit sambil menjaga aturan 1 surat aktif per perizinan.
     *
     * @param  array<string, mixed>  $validated
     *
     * @throws ValidationException
     */
    public function updateLetter(PermissionLetter $letter, array $validated): PermissionLetter
    {
        return DB::transaction(function () use ($letter, $validated): PermissionLetter {
            $newPermissionId = (int) $validated['santri_permission_id'];
            $oldPermissionId = (int) $letter->santri_permission_id;

            // Kunci parent permission secara berurutan (ascending) agar menghindari deadlock
            $idsToLock = collect([$oldPermissionId, $newPermissionId])
                ->unique()
                ->sort()
                ->values();

            $lockedPermissions = SantriPermission::query()
                ->whereIn('id', $idsToLock)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var SantriPermission $targetPermission */
            $targetPermission = $lockedPermissions->get($newPermissionId)
                ?? SantriPermission::query()->whereKey($newPermissionId)->lockForUpdate()->firstOrFail();

            $lockedLetter = PermissionLetter::query()
                ->whereKey($letter->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $newStatus = (bool) $validated['status'];

            if ($newStatus) {
                $this->ensurePermissionIsEligible(
                    $targetPermission,
                    errorKey: 'status',
                    effectiveDate: (string) $validated['effective_date']
                );

                // Nonaktifkan surat aktif lain untuk perizinan tujuan
                $otherActiveIds = PermissionLetter::query()
                    ->where('santri_permission_id', $newPermissionId)
                    ->where('status', true)
                    ->whereKeyNot($lockedLetter->getKey())
                    ->lockForUpdate()
                    ->pluck('id');

                if ($otherActiveIds->isNotEmpty()) {
                    PermissionLetter::query()
                        ->whereIn('id', $otherActiveIds)
                        ->update(['status' => false]);
                }
            }

            $lockedLetter->update([
                'santri_permission_id' => $newPermissionId,
                'formal_institution_id' => (int) $validated['formal_institution_id'],
                'effective_date' => CarbonImmutable::parse((string) $validated['effective_date'])->toDateString(),
                'status' => $newStatus,
            ]);

            return $lockedLetter->fresh(['permission', 'formalInstitution']) ?? $lockedLetter;
        }, attempts: 3);
    }

    /**
     * Menerbitkan surat izin harian untuk seluruh perizinan yang masih aktif.
     * - Satu surat aktif dipakai selama perizinan berada dalam periode efektifnya.
     * - Surat baru dibuat hanya jika belum ada surat aktif untuk sekolah santri saat ini.
     *
     * @return array{created: int, skipped: int, deactivated: int, missing_institution: int}
     */
    public function issueActiveLetters(?string $date = null): array
    {
        $targetDate = $date
            ? CarbonImmutable::parse($date)->toDateString()
            : CarbonImmutable::today()->toDateString();

        $created = 0;
        $skipped = 0;
        $deactivated = 0;
        $missingInstitution = 0;

        $permissions = SantriPermission::query()
            ->with('santri.formalInstitutionClass.formalInstitution')
            ->where('permission_status', false)
            ->whereNull('actual_finished_date')
            ->where('is_due', false)
            ->where('regulation_status', RegulationStatus::AKTIF()->value)
            ->whereDate('start_date', '<=', $targetDate)
            ->where(function ($query) use ($targetDate): void {
                $query->where(function ($sub) use ($targetDate): void {
                    $sub->whereNotNull('effective_end_date')
                        ->whereDate('effective_end_date', '>=', $targetDate);
                })->orWhere(function ($sub) use ($targetDate): void {
                    $sub->whereNull('effective_end_date')
                        ->whereNotNull('last_date')
                        ->whereDate('last_date', '>=', $targetDate);
                })->orWhere(function ($sub): void {
                    $sub->whereNull('effective_end_date')
                        ->whereNull('last_date');
                });
            })
            ->orderBy('id')
            ->get();

        foreach ($permissions as $permission) {
            $institution = $permission->santri?->formalInstitutionClass?->formalInstitution;
            if (! $institution instanceof FormalInstitution) {
                $missingInstitution++;

                continue;
            }

            DB::transaction(function () use (
                $permission,
                $institution,
                $targetDate,
                &$created,
                &$skipped,
                &$deactivated,
            ): void {
                $lockedPermission = SantriPermission::query()
                    ->whereKey($permission->getKey())
                    ->lockForUpdate()
                    ->first();

                if (! $lockedPermission || ! $this->isEligibleForDate($lockedPermission, $targetDate)) {
                    return;
                }

                $activeLetters = PermissionLetter::query()
                    ->where('santri_permission_id', $lockedPermission->getKey())
                    ->where('status', true)
                    ->orderByDesc('effective_date')
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->get();

                $activeLetterForInstitution = $activeLetters->first(
                    fn (PermissionLetter $letter): bool => (int) $letter->formal_institution_id === (int) $institution->getKey()
                );

                if ($activeLetterForInstitution instanceof PermissionLetter) {
                    $staleIds = $activeLetters
                        ->where('id', '!=', $activeLetterForInstitution->getKey())
                        ->pluck('id');

                    if ($staleIds->isNotEmpty()) {
                        $deactivated += PermissionLetter::query()
                            ->whereIn('id', $staleIds)
                            ->update(['status' => false]);
                    }

                    $skipped++;

                    return;
                }

                $previouslyRevokedForInstitution = PermissionLetter::query()
                    ->where('santri_permission_id', $lockedPermission->getKey())
                    ->where('status', false)
                    ->where('formal_institution_id', $institution->getKey())
                    ->lockForUpdate()
                    ->exists();

                if ($previouslyRevokedForInstitution) {
                    $skipped++;

                    return;
                }

                // Nonaktifkan semua surat aktif sebelumnya (mis. surat 1 Des sebelum membuat 2 Des)
                if ($activeLetters->isNotEmpty()) {
                    $deactivated += PermissionLetter::query()
                        ->whereIn('id', $activeLetters->pluck('id'))
                        ->update(['status' => false]);
                }

                PermissionLetter::query()->create([
                    'santri_permission_id' => $lockedPermission->getKey(),
                    'formal_institution_id' => $institution->getKey(),
                    'effective_date' => $targetDate,
                    'verification_token' => $this->generateUniqueToken(),
                    'status' => true,
                    'print_count' => 0,
                ]);

                $created++;
            }, attempts: 3);
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
            'deactivated' => $deactivated,
            'missing_institution' => $missingInstitution,
        ];
    }

    /**
     * Menonaktifkan seluruh surat aktif milik sebuah perizinan.
     */
    public function deactivateActiveLetters(int $santriPermissionId): int
    {
        return DB::transaction(function () use ($santriPermissionId): int {
            SantriPermission::query()
                ->whereKey($santriPermissionId)
                ->lockForUpdate()
                ->first();

            $activeIds = PermissionLetter::query()
                ->where('santri_permission_id', $santriPermissionId)
                ->where('status', true)
                ->lockForUpdate()
                ->pluck('id');

            if ($activeIds->isEmpty()) {
                return 0;
            }

            return PermissionLetter::query()
                ->whereIn('id', $activeIds)
                ->update(['status' => false]);
        }, attempts: 3);
    }

    public function revokeLetter(PermissionLetter $letter): PermissionLetter
    {
        return DB::transaction(function () use ($letter): PermissionLetter {
            $lockedLetter = PermissionLetter::query()
                ->whereKey($letter->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedLetter->status) {
                throw ValidationException::withMessages([
                    'letter' => 'Surat ini sudah dicabut.',
                ]);
            }

            $lockedLetter->update(['status' => false]);

            return $lockedLetter->fresh(['permission', 'formalInstitution']) ?? $lockedLetter;
        }, attempts: 3);
    }

    /**
     * Merapikan duplikat surat aktif (misalnya dari seeder) tanpa mengubah skema DB.
     */
    public function normalizeDuplicateActiveLetters(?int $santriPermissionId = null): int
    {
        return DB::transaction(function () use ($santriPermissionId): int {
            $permissionIds = PermissionLetter::query()
                ->select('santri_permission_id')
                ->where('status', true)
                ->when(
                    $santriPermissionId !== null,
                    fn ($q) => $q->where('santri_permission_id', $santriPermissionId)
                )
                ->groupBy('santri_permission_id')
                ->havingRaw('COUNT(*) > 1')
                ->orderBy('santri_permission_id')
                ->pluck('santri_permission_id');

            $total = 0;

            foreach ($permissionIds as $permissionId) {
                SantriPermission::query()->whereKey($permissionId)->lockForUpdate()->first();

                $staleIds = PermissionLetter::query()
                    ->where('santri_permission_id', $permissionId)
                    ->where('status', true)
                    ->orderByDesc('effective_date')
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->pluck('id')
                    ->slice(1)
                    ->values();

                if ($staleIds->isNotEmpty()) {
                    $total += PermissionLetter::query()
                        ->whereIn('id', $staleIds)
                        ->update(['status' => false]);
                }
            }

            return $total;
        }, attempts: 3);
    }

    public function hasAnotherActiveLetter(PermissionLetter $letter): bool
    {
        return PermissionLetter::query()
            ->where('santri_permission_id', $letter->santri_permission_id)
            ->where('status', true)
            ->whereKeyNot($letter->getKey())
            ->exists();
    }

    private function isEligibleForDate(SantriPermission $permission, string $targetDate): bool
    {
        if ($permission->isFinished() || $permission->is_due) {
            return false;
        }

        if ($permission->normalizedRegulationStatus() !== RegulationStatus::AKTIF()->value) {
            return false;
        }

        if ($permission->start_date === null || $permission->start_date->toDateString() > $targetDate) {
            return false;
        }

        $deadline = $permission->effective_end_date ?? $permission->last_date;
        if ($deadline !== null && $deadline->toDateString() < $targetDate) {
            return false;
        }

        return true;
    }

    /**
     * @throws ValidationException
     */
    private function ensurePermissionIsEligible(
        SantriPermission $permission,
        string $errorKey = 'santri_permission_id',
        ?string $effectiveDate = null,
    ): void {
        if ($permission->isFinished()) {
            throw ValidationException::withMessages([
                $errorKey => 'Surat tidak dapat diaktifkan karena perizinan ini sudah selesai.',
            ]);
        }

        if ($permission->regulation_status->isTerminal()) {
            throw ValidationException::withMessages([
                $errorKey => "Surat tidak dapat diaktifkan untuk perizinan berstatus {$permission->regulation_status->label}.",
            ]);
        }

        if ($permission->is_due) {
            throw ValidationException::withMessages([
                $errorKey => 'Surat tidak dapat diaktifkan karena perizinan ini sudah jatuh tempo.',
            ]);
        }

        if ($permission->normalizedRegulationStatus() === RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB()->value) {
            throw ValidationException::withMessages([
                $errorKey => 'Surat tidak dapat diaktifkan karena perizinan masih menunggu verifikasi KAMTIB.',
            ]);
        }

        if (! $permission->regulation_status->equals(RegulationStatus::AKTIF())) {
            throw ValidationException::withMessages([
                $errorKey => 'Surat hanya dapat diaktifkan untuk perizinan berstatus aktif.',
            ]);
        }

        $deadline = $permission->effective_end_date ?? $permission->last_date;
        $comparisonDate = $effectiveDate
            ? CarbonImmutable::parse($effectiveDate)->startOfDay()
            : CarbonImmutable::today()->startOfDay();
        if ($deadline !== null && $deadline->copy()->startOfDay()->lessThan($comparisonDate)) {
            throw ValidationException::withMessages([
                $errorKey => 'Surat tidak dapat diaktifkan karena masa berlaku perizinan telah berakhir.',
            ]);
        }
    }

    private function generateUniqueToken(): string
    {
        do {
            $token = Str::random(64);
        } while (PermissionLetter::query()->where('verification_token', $token)->exists());

        return $token;
    }

    public function queryActiveLettersForDate(string $effectiveDate): Builder
    {
        return PermissionLetter::query()
            ->where('status', true)
            ->whereHas('permission', function ($query) use ($effectiveDate): void {
                $query->where('permission_status', false)
                    ->whereNull('actual_finished_date')
                    ->where('is_due', false)
                    ->where('regulation_status', RegulationStatus::AKTIF()->value)
                    ->whereDate('start_date', '<=', $effectiveDate)
                    ->where(function ($sub) use ($effectiveDate): void {
                        $sub->where(function ($range) use ($effectiveDate): void {
                            $range->whereNotNull('effective_end_date')
                                ->whereDate('effective_end_date', '>=', $effectiveDate);
                        })->orWhere(function ($range) use ($effectiveDate): void {
                            $range->whereNull('effective_end_date')
                                ->whereNotNull('last_date')
                                ->whereDate('last_date', '>=', $effectiveDate);
                        })->orWhere(function ($range): void {
                            $range->whereNull('effective_end_date')
                                ->whereNull('last_date');
                        });
                    });
            });
    }

    public function getLettersForExport(int $institutionId, string $effectiveDate): Collection
    {
        return $this->queryActiveLettersForDate($effectiveDate)
            ->with([
                'formalInstitution:id,name',
                'permission.santri:id,name,nis,area_id,room_number,formal_institution_class_id',
                'permission.santri.area:id,name',
                'permission.santri.formalInstitutionClass:id,name',
                'permission.permissionType:id,name',
                'permission.serviceType:id,name',
                'permission.anamnesias:id,name',
                'permission.extensions' => fn ($q) => $q->orderByDesc('renewal_cycle'),
            ])
            ->where('formal_institution_id', $institutionId)
            ->get()
            ->sortBy(fn (PermissionLetter $letter) => $letter->permission?->santri?->name ?? '')
            ->values();
    }

    public function exportPdf(int $institutionId, string $effectiveDate): ?StreamedResponse
    {
        $institution = FormalInstitution::query()->findOrFail($institutionId);
        $letters = $this->getLettersForExport($institutionId, $effectiveDate);

        if ($letters->isEmpty()) {
            return null;
        }

        $fileName = sprintf('surat-izin-%s-%s.pdf', Str::slug($institution->name), $effectiveDate);
        $base64 = Pdf::view('pdf.permission-letters', [
            'institution' => $institution,
            'effectiveDate' => $effectiveDate,
            'letters' => $letters,
            'service' => $this,
        ])
            ->format('a4')
            ->margins(20, 22, 20, 22)
            ->base64();

        $this->recordPrintBulk($letters->pluck('id')->all());

        return response()->streamDownload(
            fn () => print (base64_decode($base64)),
            $fileName,
            ['Content-Type' => 'application/pdf']
        );
    }

    public function exportExcel(int $institutionId, string $effectiveDate): ?BinaryFileResponse
    {
        $institution = FormalInstitution::query()->findOrFail($institutionId);
        $letters = $this->getLettersForExport($institutionId, $effectiveDate);

        if ($letters->isEmpty()) {
            return null;
        }

        $fileName = sprintf('data-izin-%s-%s.xlsx', Str::slug($institution->name), $effectiveDate);
        $response = Excel::download(
            new PermissionLettersExport($letters, $institution->name),
            $fileName
        );

        $this->recordPrintBulk($letters->pluck('id')->all());

        return $response;
    }

    public function getLettersByIds(array $letterIds): Collection
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $letterIds))));
        if ($ids === []) {
            return collect();
        }

        return PermissionLetter::query()
            ->with([
                'formalInstitution:id,name',
                'permission.santri:id,name,nis,area_id,room_number,formal_institution_class_id',
                'permission.santri.area:id,name',
                'permission.santri.formalInstitutionClass:id,name',
                'permission.permissionType:id,name',
                'permission.serviceType:id,name',
                'permission.anamnesias:id,name',
                'permission.extensions' => fn ($q) => $q->orderByDesc('renewal_cycle'),
            ])
            ->whereIn('id', $ids)
            ->get()
            ->filter(fn (PermissionLetter $letter) => $letter->isCurrentlyValid())
            ->values();
    }

    public function exportSelectedPdf(array $letterIds): ?StreamedResponse
    {
        $letters = $this->getLettersByIds($letterIds);
        if ($letters->isEmpty()) {
            return null;
        }

        $fileName = sprintf('surat-izin-bulk-%s.pdf', now()->format('Ymd-His'));
        $base64 = Pdf::view('pdf.permission-letters', [
            'institution' => $letters->first()?->formalInstitution,
            'effectiveDate' => now()->toDateString(),
            'letters' => $letters,
            'service' => $this,
        ])
            ->format('a4')
            ->margins(20, 22, 20, 22)
            ->base64();

        $this->recordPrintBulk($letters->pluck('id')->all());

        return response()->streamDownload(
            fn () => print (base64_decode($base64)),
            $fileName,
            ['Content-Type' => 'application/pdf']
        );
    }

    public function exportSelectedExcel(array $letterIds): ?BinaryFileResponse
    {
        $letters = $this->getLettersByIds($letterIds);
        if ($letters->isEmpty()) {
            return null;
        }

        $fileName = sprintf('data-izin-bulk-%s.xlsx', now()->format('Ymd-His'));
        $response = Excel::download(
            new PermissionLettersExport($letters, 'Surat Izin Terpilih'),
            $fileName
        );

        $this->recordPrintBulk($letters->pluck('id')->all());

        return $response;
    }

    public function recordPrint(PermissionLetter $letter): PermissionLetter
    {
        return DB::transaction(function () use ($letter): PermissionLetter {
            $lockedLetter = PermissionLetter::query()
                ->whereKey($letter->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedLetter->update([
                'print_count' => ((int) $lockedLetter->print_count) + 1,
                'last_printed_at' => now(),
            ]);

            return $lockedLetter->fresh() ?? $lockedLetter;
        });
    }

    public function recordPrintBulk(array $letterIds): void
    {
        $now = now();

        foreach (array_chunk($letterIds, 200) as $chunk) {
            PermissionLetter::query()
                ->whereIn('id', $chunk)
                ->update([
                    'print_count' => DB::raw('print_count + 1'),
                    'last_printed_at' => $now,
                ]);
        }
    }
}
