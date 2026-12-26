<?php

namespace App\Services;

use App\Models\FormalInstitution;
use App\Models\PermissionLetter;
use App\Models\SantriPermission;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Enums\RegulationStatus;
use Illuminate\Support\Carbon;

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
        ->with(['santri:id,name,formal_institution_class_id', 'santri.formalInstitutionClass:id,formal_institution_id'])
        ->where('regulation_status', RegulationStatus::AKTIF()->value)
        ->whereDate('start_date', '<=', $dateString)
        ->get();

    foreach ($permissions as $permission) {
        $endDate = ($permission->effective_end_date ?? $permission->last_date)?->toDateString();

        // Lewati jika sudah melewati batas akhir efektif
        if ($endDate !== null && $dateString > $endDate) {
            continue;
        }

        // Ambil sekolah langsung dari atribut santri
        $institutionId = $permission->santri?->formal_institution_id
            ?? $permission->santri?->formalInstitutionClass?->formal_institution_id;

        if (! $institutionId) {
            $summary['missing_institution']++;
            continue;
        }

        // Deteksi surat izin yang masih berlaku agar tidak duplikasi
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
}
