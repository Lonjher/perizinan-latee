<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\PermissionExtensionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $santri_permission_id
 * @property Carbon $last_previous_permission_date
 * @property Carbon $last_new_permission_date
 * @property string|null $applicant_name
 * @property string|null $reason
 * @property string $submission_method
 * @property string|null $attachment
 * @property bool $is_due
 * @property int $renewal_cycle
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'santri_permission_id',
    'last_previous_permission_date',
    'last_new_permission_date',
    'applicant_name',
    'reason',
    'submission_method',
    'attachment',
    'is_due',
    'renewal_cycle',
])]
class PermissionExtension extends Model
{
    /** @use HasFactory<PermissionExtensionFactory> */
    use SoftDeletes, HasFactory;

    protected function casts(): array
    {
        return [
            'last_previous_permission_date' => 'date',
            'last_new_permission_date' => 'date',
            'is_due' => 'boolean',
            'renewal_cycle' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<SantriPermission, $this>
     */
    public function permission(): BelongsTo
    {
        return $this->belongsTo(SantriPermission::class, 'santri_permission_id');
    }

    /**
     * @return HasMany<SantriViolation, $this>
     */
    public function violations(): HasMany
    {
        return $this->hasMany(SantriViolation::class);
    }
}
