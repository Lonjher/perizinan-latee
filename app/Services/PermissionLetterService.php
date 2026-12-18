<?php

namespace App\Services;

use App\Models\FormalInstitution;
use App\Models\PermissionLetter;
use App\Models\SantriPermission;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
}
