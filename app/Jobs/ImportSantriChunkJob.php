<?php

namespace App\Jobs;

use App\Models\Santri;
use App\Models\SantriImport;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ImportSantriChunkJob implements ShouldQueue
{
    use Batchable, Queueable;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /**
     * @param  array<int, array<string, mixed>>  $chunk
     */
    public function __construct(
        public int $importId,
        public array $chunk,
    ) {}

    public function handle(): void
    {
        $import = SantriImport::query()->find($this->importId);
        if (! $import) {
            return;
        }

        if ($import->status === 'pending') {
            $import->update([
                'status' => 'processing',
                'started_at' => $import->started_at ?? now(),
            ]);
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $failures = [];

        foreach ($this->chunk as $item) {
            if (empty($item['valid'])) {
                $skipped++;
                continue;
            }

            $data = $item['data'];

            try {
                DB::transaction(function () use ($data, &$created, &$updated): void {
                    $existing = Santri::query()->where('nis', $data['nis'])->first();

                    $payload = [
                        'nis' => $data['nis'],
                        'name' => $data['name'],
                        'birth_place' => $data['birth_place'],
                        'birth_date' => $data['birth_date'],
                        'formal_institution_class_id' => $data['formal_institution_class_id'],
                        'area_id' => $data['area_id'],
                        'room_number' => $data['room_number'],
                        'parent_name' => $data['parent_name'],
                        'parent_phone_number' => $data['parent_phone_number'],
                        'status' => $data['status'],
                    ];

                    if ($existing) {
                        $existing->update($payload);
                        $updated++;
                    } else {
                        Santri::query()->create($payload);
                        $created++;
                    }
                });
            } catch (\Throwable $e) {
                $failures[] = [
                    'row' => (int) ($item['row'] ?? 0),
                    'reason' => $e->getMessage(),
                ];
            }
        }

        $processedInChunk = count($this->chunk);
        $failedInChunk = count($failures);

        DB::transaction(function () use ($created, $updated, $skipped, $failedInChunk, $processedInChunk, $failures): void {
            /** @var SantriImport|null $locked */
            $locked = SantriImport::query()
                ->whereKey($this->importId)
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                return;
            }

            $mergedFailures = array_merge($locked->failures ?? [], $failures);
            // Batasi penyimpanan detail error agar kolom JSON tetap ringan
            if (count($mergedFailures) > 100) {
                $mergedFailures = array_slice($mergedFailures, 0, 100);
            }

            $newProcessed = $locked->processed_rows + $processedInChunk;
            $isFinished = $newProcessed >= $locked->total_rows;

            $locked->update([
                'processed_rows' => $newProcessed,
                'created_count' => $locked->created_count + $created,
                'updated_count' => $locked->updated_count + $updated,
                'skipped_count' => $locked->skipped_count + $skipped,
                'failed_count' => $locked->failed_count + $failedInChunk,
                'failures' => $mergedFailures,
                'status' => $isFinished ? 'completed' : 'processing',
                'finished_at' => $isFinished ? now() : null,
            ]);
        });
    }

    public function failed(\Throwable $exception): void
    {
        $import = SantriImport::query()->find($this->importId);
        if (! $import) {
            return;
        }

        $failures = $import->failures ?? [];
        $failures[] = [
            'row' => 0,
            'reason' => 'Job chunk gagal: ' . $exception->getMessage(),
        ];

        $import->update([
            'status' => 'failed',
            'failures' => array_slice($failures, 0, 100),
            'finished_at' => now(),
        ]);
    }
}