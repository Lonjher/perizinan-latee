<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SantriImport extends Model
{
    protected $fillable = [
        'user_id',
        'batch_id',
        'file_name',
        'status', // pending | processing | completed | failed | cancelled
        'total_rows',
        'processed_rows',
        'created_count',
        'updated_count',
        'skipped_count',
        'failed_count',
        'failures',
        'created_santri_ids',
        'started_at',
        'finished_at',
        'rollback_on_cancel',
    ];

    protected function casts(): array
    {
        return [
            'failures' => 'array',
            'created_santri_ids' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'rollback_on_cancel' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function progressPercent(): int
    {
        if ($this->total_rows <= 0) {
            return $this->status === 'completed' ? 100 : 0;
        }

        return min(100, (int) round(($this->processed_rows / $this->total_rows) * 100));
    }

    public function isRunning(): bool
    {
        return in_array($this->status, ['pending', 'processing'], true);
    }
}