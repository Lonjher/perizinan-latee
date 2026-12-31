<?php

namespace App\Console\Commands;

use App\Services\PermissionLetterService;
use Illuminate\Console\Command;

class GeneratePermissionLetters extends Command
{
    protected $signature = 'permission-letters:generate {--date= : Tanggal berlaku surat (YYYY-MM-DD)}';

    protected $description = 'Otomatis menerbitkan surat izin untuk santri yang perizinannya masih aktif.';

    public function handle(PermissionLetterService $service): int
    {
        $summary = $service->issueActiveLetters($this->option('date'));
        $deactivated = (int) ($summary['deactivated'] ?? 0);

        $this->info(
            "Selesai: {$summary['created']} dibuat, {$summary['skipped']} dilewati (sudah ada), "
            . "{$deactivated} surat lama dinonaktifkan, {$summary['missing_institution']} tanpa sekolah."
        );

        return self::SUCCESS;
    }
}