<?php

namespace App\Models;

use App\Enums\ViolationType;
use Carbon\Carbon;
use Database\Factories\SantriViolationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $santri_permission_id
 * @property int $santri_id
 * @property int|null $permission_extension_id
 * @property ViolationType $violation_type
 * @property bool|null $is_exemption
 * @property string|null $exemption_excuse
 * @property int|null $day_count
 * @property bool $is_verified
 * @property Carbon|null $verified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'santri_permission_id',
    'santri_id',
    'permission_extension_id',
    'violation_type',
    'is_exemption',
    'exemption_excuse',
    'day_count',
    'is_verified',
    'verified_at',
])]
class SantriViolation extends Model
{
    /** @use HasFactory<SantriViolationFactory> */
    use SoftDeletes, HasFactory;

    protected function casts(): array
    {
        return [
            'violation_type' => ViolationType::class,
            'is_exemption' => 'boolean',
            'day_count' => 'integer',
            'is_verified' => 'boolean',
            'verified_at' => 'datetime',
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
     * @return BelongsTo<Santri, $this>
     */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class);
    }

    /**
     * @return BelongsTo<PermissionExtension, $this>
     */
    public function extension(): BelongsTo
    {
        return $this->belongsTo(PermissionExtension::class, 'permission_extension_id');
    }
}
