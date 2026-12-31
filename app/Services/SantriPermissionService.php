<?php

namespace App\Services;

use App\Enums\RegulationStatus;
use App\Enums\ViolationType;
use App\Models\PermissionExtension;
use App\Models\PermissionLetter;
use App\Models\Santri;
use App\Models\SantriPermission;
use App\Models\SantriViolation;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SantriPermissionService
{
    /**
     * Membuat perizinan santri baru dan menyinkronkan batas akhir aktif + anamnesa (jika sakit).
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array{anamnesia_id: int, notes?: string|null}>  $anamnesias
     */
    public function createPermission(array $data, array $anamnesias = []): SantriPermission
    {
        return DB::transaction(function () use ($data, $anamnesias): SantriPermission {
            $santriId = (int) $data['santri_id'];

            Santri::query()->whereKey($santriId)->lockForUpdate()->firstOrFail();

            if ($this->hasOngoingPermission($santriId)) {
                throw new InvalidArgumentException(
                    'Santri ini masih memiliki perizinan aktif atau menunggu verifikasi.'
                );
            }

            $isSick = (bool) ($data['is_sick'] ?? false);
            $isHome = (bool) ($data['is_home'] ?? false);
            $startDate = Carbon::parse($data['start_date'])->startOfDay();
            $lastDate = isset($data['last_date']) && $data['last_date'] !== ''
                ? Carbon::parse($data['last_date'])->startOfDay()
                : null;

            $regulationStatus = $this->resolveInitialRegulationStatus($isHome, $startDate, $isSick);

            $tpToPDate = isset($data['tp_to_p_date']) && $data['tp_to_p_date'] !== ''
                ? Carbon::parse((string) $data['tp_to_p_date'])->startOfDay()
                : null;

            $permission = SantriPermission::create([
                'santri_id' => $santriId,
                'is_sick' => $isSick,
                'is_home' => $isHome,
                'service_type_id' => $isSick ? ($data['service_type_id'] ?? null) : null,
                'santri_permission_type_id' => $isSick ? null : ($data['santri_permission_type_id'] ?? null),
                'note_necessity' => $data['note_necessity'] ?? null,
                'start_date' => $startDate,
                'last_date' => $lastDate,
                'effective_end_date' => $lastDate,
                'tp_to_p_date' => $tpToPDate,
                'applicant_name' => $data['applicant_name'] ?? null,
                'applicant_family_status' => $data['applicant_family_status'] ?? null,
                'applicant_phone_number' => $data['applicant_phone_number'] ?? null,
                'is_due' => false,
                'regulation_status' => $regulationStatus,
                'permission_status' => false,
                'rejection_excuse' => $data['rejection_excuse'] ?? null,
                'actual_finished_date' => null,
            ]);

            if ($isSick && ! empty($anamnesias)) {
                $syncData = [];
                foreach ($anamnesias as $item) {
                    $syncData[(int) $item['anamnesia_id']] = [
                        'notes' => $item['notes'] ?? null,
                    ];
                }
                $permission->anamnesias()->sync($syncData);
            }

            return $permission->fresh(['anamnesias', 'serviceType', 'permissionType']) ?? $permission;
        });
    }

    /**
     * Memeriksa apakah santri masih memiliki perizinan yang belum selesai dan tidak terminal.
     */
    public function hasOngoingPermission(int $santriId, ?int $ignorePermissionId = null): bool
    {
        return SantriPermission::query()
            ->where('santri_id', $santriId)
            ->when($ignorePermissionId !== null, fn ($q) => $q->whereKeyNot($ignorePermissionId))
            ->whereNull('actual_finished_date')
            ->where('permission_status', false)
            ->whereNotIn('regulation_status', [
                RegulationStatus::SELESAI()->value,
                RegulationStatus::DITOLAK()->value,
            ])
            ->exists();
    }

    /**
     * Menentukan status regulasi awal:
     * - Izin non-sakit (dibuat langsung oleh KAMTIB) langsung aktif / terjadwal.
     * - Izin sakit pulang (dibuat oleh DOK) menunggu verifikasi KAMTIB.
     * - Izin sakit tidak pulang langsung aktif / terjadwal.
     */
    public function resolveInitialRegulationStatus(bool $isHome, CarbonInterface $startDate, bool $isSick = true): RegulationStatus
    {
        if ($isSick && $isHome) {
            return RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB();
        }

        if ($startDate->copy()->startOfDay()->greaterThan(CarbonImmutable::now()->startOfDay())) {
            return RegulationStatus::DIJADWALKAN();
        }

        return RegulationStatus::AKTIF();
    }

    /**
     * Menambahkan siklus perpanjangan perizinan, memperbarui batas aktif,
     * dan mencatat pelanggaran `lambat_perpanjang` jika diajukan melewati batas sebelumnya.
     *
     * @param  array<string, mixed>  $data
     */
    public function extendPermission(
        SantriPermission $permission,
        array $data,
        ?CarbonInterface $submittedAt = null
    ): PermissionExtension {
        return DB::transaction(function () use ($permission, $data, $submittedAt): PermissionExtension {
            /** @var SantriPermission $lockedPermission */
            $lockedPermission = SantriPermission::query()
                ->whereKey($permission->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPermission->regulation_status->isTerminal()) {
                throw new InvalidArgumentException('Perizinan dengan status terminal tidak dapat diperpanjang.');
            }

            if ($lockedPermission->actual_finished_date !== null) {
                throw new InvalidArgumentException('Perizinan yang sudah selesai tidak dapat diperpanjang.');
            }
            if ($lockedPermission->permission_status) {
                throw new InvalidArgumentException('Perizinan yang sudah selesai tidak dapat diperpanjang.');
            }
            if (! $lockedPermission->regulation_status->equals(
                RegulationStatus::AKTIF(),
                RegulationStatus::KADALUARSA()
            )) {
                throw new InvalidArgumentException('Perizinan harus berstatus aktif atau kadaluarsa sebelum diperpanjang.');
            }

            $previousDeadline = $lockedPermission->effective_end_date ?? $lockedPermission->last_date;
            if ($previousDeadline === null) {
                throw new InvalidArgumentException('Perizinan tidak memiliki tanggal batas akhir sebelumnya untuk diperpanjang.');
            }

            $newDeadline = Carbon::parse($data['last_new_permission_date'])->startOfDay();
            if ($newDeadline->lessThan($previousDeadline->copy()->startOfDay())) {
                throw new InvalidArgumentException('Tanggal perpanjangan tidak boleh mendahului batas akhir sebelumnya.');
            }
            $submittedDate = Carbon::parse($submittedAt ?? ($data['submitted_at'] ?? now()))->startOfDay();
            $canReactivate = $newDeadline->greaterThanOrEqualTo(CarbonImmutable::today()->startOfDay());

            $nextCycle = ((int) PermissionExtension::query()
                ->withTrashed()
                ->where('santri_permission_id', $lockedPermission->getKey())
                ->max('renewal_cycle')) + 1;

            $extension = PermissionExtension::create([
                'santri_permission_id' => $lockedPermission->getKey(),
                'last_previous_permission_date' => $previousDeadline,
                'last_new_permission_date' => $newDeadline,
                'applicant_name' => $data['applicant_name'] ?? $lockedPermission->applicant_name,
                'reason' => $data['reason'] ?? null,
                'submission_method' => $data['submission_method'],
                'attachment' => $data['attachment'] ?? null,
                'is_due' => ! $canReactivate,
                'renewal_cycle' => $nextCycle,
            ]);

            $lockedPermission->update([
                'effective_end_date' => $newDeadline,
                'is_due' => ! $canReactivate,
                'regulation_status' => $canReactivate
                    ? RegulationStatus::AKTIF()
                    : RegulationStatus::KADALUARSA(),
            ]);

            $lateDays = $this->calculateLateDays($previousDeadline, $submittedDate);
            if ($lateDays > 0) {
                $existingOverdueViolation = SantriViolation::query()
                    ->where('santri_permission_id', $lockedPermission->getKey())
                    ->whereNull('permission_extension_id')
                    ->whereIn('violation_type', [
                        ViolationType::LAMBAT_KEMBALI()->value,
                        ViolationType::LAMBAT_VERIFIKASI()->value,
                    ])
                    ->where('is_verified', false)
                    ->first();

                if ($existingOverdueViolation instanceof SantriViolation) {
                    $existingOverdueViolation->update([
                        'permission_extension_id' => $extension->getKey(),
                        'violation_type' => ViolationType::LAMBAT_PERPANJANG(),
                        'day_count' => $lateDays,
                    ]);
                } else {
                    SantriViolation::create([
                        'santri_permission_id' => $lockedPermission->getKey(),
                        'santri_id' => $lockedPermission->santri_id,
                        'permission_extension_id' => $extension->getKey(),
                        'violation_type' => ViolationType::LAMBAT_PERPANJANG(),
                        'day_count' => $lateDays,
                        'is_verified' => false,
                    ]);
                }
            }

            // Aktifkan kembali surat izin terakhir sesuai tanggal pengajuan perpanjangan
            // jika sebelumnya sempat dinonaktifkan saat jatuh tempo, atau terbitkan surat baru
            // jika belum pernah ada surat dan batas akhir baru masih berlaku.
            if ($canReactivate) {
                $activeLetterIds = PermissionLetter::query()
                    ->where('santri_permission_id', $lockedPermission->getKey())
                    ->where('status', true)
                    ->lockForUpdate()
                    ->pluck('id');

                $latestLetter = PermissionLetter::query()
                    ->where('santri_permission_id', $lockedPermission->getKey())
                    ->latest('effective_date')
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();

                if ($latestLetter instanceof PermissionLetter) {
                    $otherActiveIds = $activeLetterIds
                        ->reject(fn ($id) => (int) $id === (int) $latestLetter->getKey());

                    if ($otherActiveIds->isNotEmpty()) {
                        PermissionLetter::query()
                            ->whereIn('id', $otherActiveIds)
                            ->update(['status' => false]);
                    }

                    if (! $latestLetter->status) {
                        $santri = $lockedPermission->santri()->with('formalInstitutionClass')->first();
                        $institutionId = $santri?->formalInstitutionClass?->formal_institution_id;

                        if ((int) $latestLetter->formal_institution_id === (int) $institutionId) {
                            $latestLetter->update([
                                'status' => true,
                                'effective_date' => $submittedDate->toDateString(),
                            ]);
                        } else {
                            $institution = $santri?->formalInstitutionClass?->formalInstitution;
                            if ($institution !== null) {
                                app(PermissionLetterService::class)->issueLetter(
                                    $lockedPermission,
                                    $institution,
                                    $submittedDate->toDateString(),
                                    true
                                );
                            }
                        }
                    } else {
                        PermissionLetter::query()
                            ->where('santri_permission_id', $lockedPermission->getKey())
                            ->where('status', true)
                            ->update(['status' => false]);
                    }
                } else {
                    $santri = $lockedPermission->santri()->with('formalInstitutionClass')->first();
                    $institution = $santri?->formalInstitutionClass?->formalInstitution;
                    if ($institution !== null) {
                        app(PermissionLetterService::class)->issueLetter(
                            $lockedPermission,
                            $institution,
                            $submittedDate->toDateString(),
                            true
                        );
                    }
                }
            } else {
                PermissionLetter::query()
                    ->where('santri_permission_id', $lockedPermission->getKey())
                    ->where('status', true)
                    ->update(['status' => false]);
            }

            return $extension;
        });
    }

    /**
     * Menyelesaikan perizinan (`actual_finished_date` + `permission_status = true` + `regulation_status = selesai`),
     * menonaktifkan seluruh surat izin aktif terkait, dan mencatat/memperbarui pelanggaran bila terlambat.
     */
    public function finishPermission(
        SantriPermission $permission,
        CarbonInterface|string $actualFinishedDate,
        ?RegulationStatus $regulationStatus = null,
        ?bool $isExemption = null,
        ?string $exemptionExcuse = null,
    ): SantriPermission {
        return DB::transaction(function () use (
            $permission,
            $actualFinishedDate,
            $regulationStatus,
            $isExemption,
            $exemptionExcuse,
        ): SantriPermission {
            /** @var SantriPermission $locked */
            $locked = SantriPermission::query()
                ->whereKey($permission->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isFinished() || $locked->regulation_status->isTerminal()) {
                throw new InvalidArgumentException('Perizinan sudah selesai atau berstatus terminal.');
            }

            if ($regulationStatus !== null && ! $regulationStatus->equals(RegulationStatus::SELESAI())) {
                throw new InvalidArgumentException('Status penyelesaian hanya boleh SELESAI.');
            }

            $finishedDate = Carbon::parse($actualFinishedDate)->startOfDay();
            $deadline = $locked->effective_end_date ?? $locked->last_date;

            $locked->update([
                'actual_finished_date' => $finishedDate,
                'permission_status' => true,
                'regulation_status' => $regulationStatus ?? RegulationStatus::SELESAI(),
                'is_due' => false,
            ]);

            // Nonaktifkan seluruh surat izin aktif milik perizinan ini
            PermissionLetter::query()
                ->where('santri_permission_id', $locked->getKey())
                ->where('status', true)
                ->update(['status' => false]);

            // Sinkronisasi pelanggaran keterlambatan (lambat_kembali / lambat_verifikasi)
            if ($deadline !== null) {
                $lateDays = $this->calculateLateDays($deadline, $finishedDate);

                if ($lateDays > 0) {
                    $violationType = $locked->is_home
                        ? ViolationType::LAMBAT_KEMBALI()
                        : ViolationType::LAMBAT_VERIFIKASI();

                    $existing = SantriViolation::query()
                        ->where('santri_permission_id', $locked->getKey())
                        ->whereNull('permission_extension_id')
                        ->where('violation_type', $violationType->value)
                        ->lockForUpdate()
                        ->first();

                    $exemptionPayload = [];
                    if ($isExemption !== null || $exemptionExcuse !== null) {
                        $exemptionPayload = [
                            'is_exemption' => (bool) $isExemption,
                            'exemption_excuse' => $isExemption ? $exemptionExcuse : null,
                        ];
                    }

                    if ($existing instanceof SantriViolation) {
                        if (! $existing->is_verified) {
                            $existing->update([
                                'day_count' => max((int) ($existing->day_count ?? 0), $lateDays),
                                ...$exemptionPayload,
                            ]);
                        }
                    } else {
                        SantriViolation::create([
                            'santri_permission_id' => $locked->getKey(),
                            'santri_id' => $locked->santri_id,
                            'permission_extension_id' => null,
                            'violation_type' => $violationType,
                            'day_count' => $lateDays,
                            'is_verified' => false,
                            ...$exemptionPayload,
                        ]);
                    }
                }
            }

            return $locked->fresh(['violations']) ?? $locked;
        });
    }

    /**
     * Menghitung selisih hari keterlambatan (>= 0) antara batas akhir dan tanggal aktual.
     */
    public function calculateLateDays(CarbonInterface $deadline, CarbonInterface $actualDate): int
    {
        $start = Carbon::parse($deadline)->startOfDay();
        $end = Carbon::parse($actualDate)->startOfDay();

        if ($end->lessThanOrEqualTo($start)) {
            return 0;
        }

        return max(0, (int) $start->diffInDays($end, false));
    }
}
