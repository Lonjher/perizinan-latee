<?php

namespace App\Services;

use App\Enums\RegulationStatus;
use App\Exports\PermissionLettersExport;
use App\Models\FormalInstitution;
use App\Models\PermissionLetter;
use App\Models\SantriPermission;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PermissionLetterService
{
    /**
     * Menerbitkan surat izin baru dengan token verifikasi unik untuk QR code.
     */
    public function issueLetter(
        SantriPermission $permission,
        FormalInstitution $institution,
        CarbonInterface|string $effectiveDate,
        bool $status = true
    ): PermissionLetter {
        return DB::transaction(function () use ($permission, $institution, $effectiveDate, $status): PermissionLetter {
            return PermissionLetter::create([
                'santri_permission_id' => $permission->getKey(),
                'formal_institution_id' => $institution->getKey(),
                'effective_date' => $effectiveDate,
                'verification_token' => $this->generateUniqueToken(),
                'status' => $status,
                'print_count' => 0,
                'last_printed_at' => null,
            ]);
        });
    }

    /**
     * Menerbitkan surat izin otomatis untuk semua perizinan aktif pada tanggal tertentu (default hari ini).
     *
     * @return array{created: int, skipped: int, missing_institution: int}
     */
    public function issueActiveLetters(CarbonInterface|string|null $effectiveDate = null): array
    {
        $date = $effectiveDate
            ? Carbon::parse($effectiveDate)->startOfDay()
            : now()->startOfDay();
        $dateString = $date->toDateString();

        $summary = [
            'created' => 0,
            'skipped' => 0,
            'missing_institution' => 0,
        ];

        $permissions = SantriPermission::query()
            ->with([
                'santri:id,name,formal_institution_class_id',
                'santri.formalInstitutionClass:id,formal_institution_id',
            ])
            ->where('regulation_status', RegulationStatus::AKTIF()->value)
            ->whereNull('actual_finished_date')
            ->where('permission_status', false)
            ->whereDate('start_date', '<=', $dateString)
            ->get();

        foreach ($permissions as $permission) {
            $endDate = ($permission->effective_end_date ?? $permission->last_date)?->toDateString();

            if ($endDate !== null && $dateString > $endDate) {
                continue;
            }

            $institutionId = $permission->santri?->formal_institution_id
                ?? $permission->santri?->formalInstitutionClass?->formal_institution_id;

            if (! $institutionId) {
                $summary['missing_institution']++;
                continue;
            }

            $alreadyExists = PermissionLetter::query()
                ->where('santri_permission_id', $permission->getKey())
                ->where('status', true)
                ->whereDate('effective_date', $dateString)
                ->exists();

            if ($alreadyExists) {
                $summary['skipped']++;
                continue;
            }

            $institution = FormalInstitution::query()->find($institutionId);
            if (! $institution) {
                $summary['missing_institution']++;
                continue;
            }

            $this->issueLetter($permission, $institution, $dateString, true);
            $summary['created']++;
        }

        return $summary;
    }

    /**
     * Mengambil surat izin valid berdasarkan sekolah formal dan tanggal berlaku.
     *
     * @return Collection<int, PermissionLetter>
     */
    public function getLettersForExport(int $institutionId, string $effectiveDate): Collection
    {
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
            ->where('formal_institution_id', $institutionId)
            ->whereDate('effective_date', $effectiveDate)
            ->where('status', true)
            ->get()
            ->sortBy(fn (PermissionLetter $l) => $l->permission?->santri?->name ?? '')
            ->values();
    }

    /**
     * Menghasilkan download PDF (1 halaman per santri) dengan Spatie Laravel PDF
     * dan mencatat riwayat cetak.
     */
    public function exportPdf(int $institutionId, string $effectiveDate): ?StreamedResponse
    {
        $institution = FormalInstitution::query()->findOrFail($institutionId);
        $letters = $this->getLettersForExport($institutionId, $effectiveDate);

        if ($letters->isEmpty()) {
            return null;
        }

        $fileName = sprintf(
            'surat-izin-%s-%s.pdf',
            Str::slug($institution->name),
            $effectiveDate
        );

        $base64 = Pdf::view('pdf.permission-letters', [
            'institution' => $institution,
            'effectiveDate' => $effectiveDate,
            'letters' => $letters,
            'service' => $this,
        ])
            ->format('a4')
            ->margins(20, 22, 20, 22)
            ->base64();

        // Panggil sekali setelah PDF berhasil dibuat
        $this->recordPrintBulk($letters->pluck('id')->all());

        return response()->streamDownload(
            fn () => print (base64_decode($base64)),
            $fileName,
            ['Content-Type' => 'application/pdf']
        );
    }

    /**
     * Menghasilkan download Excel (1 baris per santri) dengan Laravel Excel.
     */
    public function exportExcel(int $institutionId, string $effectiveDate): ?BinaryFileResponse
    {
        $institution = FormalInstitution::query()->findOrFail($institutionId);
        $letters = $this->getLettersForExport($institutionId, $effectiveDate);

        if ($letters->isEmpty()) {
            return null;
        }

        $fileName = sprintf(
            'data-izin-%s-%s.xlsx',
            Str::slug($institution->name),
            $effectiveDate
        );

        $response = Excel::download(
            new PermissionLettersExport($letters, $institution->name),
            $fileName
        );

        // Tandai surat sebagai sudah dicetak/diekspor (print_count & last_printed_at)
        $this->recordPrintBulk($letters->pluck('id')->all());

        return $response;
    }

    /**
     * Mengambil surat izin valid berdasarkan daftar ID surat yang dipilih.
     *
     * @param  array<int, int|string>  $letterIds
     * @return Collection<int, PermissionLetter>
     */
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
            ->filter(fn (PermissionLetter $l) => $l->isCurrentlyValid())
            ->sortBy(fn (PermissionLetter $l) => $l->permission?->santri?->name ?? '')
            ->values();
    }

    /**
     * Bulk export PDF berdasarkan surat perizinan santri yang dipilih.
     *
     * @param  array<int, int|string>  $letterIds
     */
    public function exportSelectedPdf(array $letterIds): ?StreamedResponse
    {
        $letters = $this->getLettersByIds($letterIds);
        if ($letters->isEmpty()) {
            return null;
        }

        $first = $letters->first();
        $fileName = sprintf('surat-izin-bulk-%s.pdf', now()->format('Ymd-His'));

        $base64 = Pdf::view('pdf.permission-letters', [
            'institution' => $first?->formalInstitution,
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

    /**
     * Bulk export Excel berdasarkan surat perizinan santri yang dipilih.
     *
     * @param  array<int, int|string>  $letterIds
     */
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

    /**
     * Mencatat proses cetak surat izin dan menambah `print_count`.
     */
    public function recordPrint(PermissionLetter $letter): PermissionLetter
    {
        return DB::transaction(function () use ($letter): PermissionLetter {
            /** @var PermissionLetter $lockedLetter */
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

    /**
     * Membuat URL verifikasi QR code berdasarkan `verification_token`.
     */
    public function verificationUrl(PermissionLetter $letter): string
    {
        return url('/surat-izin/verifikasi/' . $letter->verification_token);
    }

    protected function generateUniqueToken(): string
    {
        do {
            $token = Str::random(64);
        } while (PermissionLetter::query()->withTrashed()->where('verification_token', $token)->exists());

        return $token;
    }

    /**
     * Mencatat cetak secara massal per chunk agar jauh lebih cepat daripada loop satu per satu.
     *
     * @param  array<int, int>  $letterIds
     */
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