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
        if ($this->batch()?->cancelled()) {
            return;
        }

        $import = SantriImport::query()->find($this->importId);
        if (! $import || $import->status === 'cancelled') {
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
        $createdIds = [];
        $failures = [];

        foreach ($this->chunk as $item) {
            // Hentikan segera jika dibatalkan di tengah proses chunk
            if ($this->batch()?->cancelled() || SantriImport::query()->whereKey($this->importId)->value('status') === 'cancelled') {
                break;
            }

            if (empty($item['valid'])) {
                $skipped++;

                continue;
            }

            $data = $item['data'];

            try {
                DB::transaction(function () use ($data, &$created, &$updated, &$createdIds): void {
                    $existing = Santri::withTrashed()->where('nis', $data['nis'])->first();

                    $payload = [
                        'nis' => $data['nis'],
                        'name' => $data['name'],
                        'birth_place' => $data['birth_place'],
                        'birth_date' => $data['birth_date'],
                        'address' => $data['address'] ?? null,
                        'formal_institution_class_id' => $data['formal_institution_class_id'],
                        'area_id' => $data['area_id'],
                        'room_number' => $data['room_number'],
                        'parent_name' => $data['parent_name'],
                        'parent_phone_number' => $data['parent_phone_number'],
                        'status' => $data['status'],
                    ];

                    if ($existing) {
                        if ($existing->trashed()) {
                            $existing->restore();
                        }
                        $existing->update($payload);
                        $updated++;
                    } else {
                        $santri = Santri::query()->create($payload);
                        $createdIds[] = $santri->id;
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

        $processedInChunk = $created + $updated + $skipped + count($failures);

        DB::transaction(function () use ($created, $updated, $skipped, $createdIds, $processedInChunk, $failures): void {
            /** @var SantriImport|null $locked */
            $locked = SantriImport::query()
                ->whereKey($this->importId)
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                return;
            }

            $mergedFailures = array_merge($locked->failures ?? [], $failures);
            if (count($mergedFailures) > 100) {
                $mergedFailures = array_slice($mergedFailures, 0, 100);
            }

            $mergedCreatedIds = array_values(array_unique(array_merge($locked->created_santri_ids ?? [], $createdIds)));

            // Jika sudah dibatalkan saat chunk ini berjalan, simpan ID baru tapi jangan ubah status ke completed
            if ($locked->status === 'cancelled') {
                if ($locked->rollback_on_cancel) {
                    $idsToDelete = array_values(array_unique(array_merge(
                        $locked->created_santri_ids ?? [],
                        $createdIds
                    )));

                    if (! empty($idsToDelete)) {
                        Santri::query()->whereIn('id', $idsToDelete)->forceDelete();
                    }

                    $locked->update([
                        'processed_rows' => $locked->processed_rows + $processedInChunk,
                        'created_count' => 0,
                        'updated_count' => $locked->updated_count + $updated,
                        'skipped_count' => $locked->skipped_count + $skipped,
                        'failed_count' => $locked->failed_count + count($failures),
                        'failures' => $mergedFailures,
                        'created_santri_ids' => [],
                    ]);

                    return;
                }

                $locked->update([
                    'processed_rows' => $locked->processed_rows + $processedInChunk,
                    'created_count' => $locked->created_count + $created,
                    'updated_count' => $locked->updated_count + $updated,
                    'skipped_count' => $locked->skipped_count + $skipped,
                    'failed_count' => $locked->failed_count + count($failures),
                    'failures' => $mergedFailures,
                    'created_santri_ids' => $mergedCreatedIds,
                ]);

                return;
            }

            $newProcessed = $locked->processed_rows + $processedInChunk;
            $isFinished = $newProcessed >= $locked->total_rows;

            $locked->update([
                'processed_rows' => $newProcessed,
                'created_count' => $locked->created_count + $created,
                'updated_count' => $locked->updated_count + $updated,
                'skipped_count' => $locked->skipped_count + $skipped,
                'failed_count' => $locked->failed_count + count($failures),
                'failures' => $mergedFailures,
                'created_santri_ids' => $mergedCreatedIds,
                'status' => $isFinished ? 'completed' : 'processing',
                'finished_at' => $isFinished ? now() : null,
            ]);
        });
    }

    public function failed(\Throwable $exception): void
    {
        DB::transaction(function () use ($exception): void {
            $import = SantriImport::query()
                ->whereKey($this->importId)
                ->lockForUpdate()
                ->first();

            if (! $import || in_array($import->status, ['cancelled', 'completed'], true)) {
                return;
            }

            $failures = $import->failures ?? [];
            $failures[] = [
                'row' => 0,
                'reason' => 'Job chunk gagal: '.$exception->getMessage(),
            ];

            $import->update([
                'status' => 'failed',
                'failures' => array_slice($failures, 0, 100),
                'finished_at' => now(),
            ]);
        });
    }
}
