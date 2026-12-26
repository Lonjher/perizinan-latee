<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('imports:cleanup-temp', function () {
    $disk = Storage::disk('local');
    $cutoff = now()->subHours(24)->getTimestamp();
    $deleted = 0;

    foreach ($disk->files('imports') as $path) {
        if (! str_starts_with(basename($path), 'santri-') || ! str_ends_with($path, '.json')) {
            continue;
        }

        if ($disk->lastModified($path) < $cutoff) {
            $disk->delete($path);
            $deleted++;
        }
    }

    $this->info("Pembersihan selesai: {$deleted} file JSON sementara dihapus.");
})->purpose('Hapus file JSON sementara hasil upload import santri yang berusia lebih dari 24 jam.');

Schedule::command('permissions:evaluate-due')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('permission-letters:generate')->dailyAt('06:00');

Schedule::command('imports:cleanup-temp')->dailyAt('02:00');