<?php

namespace App\Models;

use App\Enums\RegulationStatus;
use Carbon\Carbon;
use Database\Factories\SantriPermissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $santri_id
 * @property bool $is_sick
 * @property bool $is_home
 * @property int|null $service_type_id
 * @property int|null $santri_permission_type_id
 * @property string|null $note_necessity
 * @property Carbon $start_date
 * @property Carbon|null $last_date
 * @property Carbon|null $effective_end_date
 * @property Carbon|null $tp_to_p_date
 * @property string|null $applicant_name
 * @property string|null $applicant_family_status
 * @property string|null $applicant_phone_number
 * @property bool $is_due
 * @property RegulationStatus $regulation_status
 * @property bool $permission_status
 * @property string|null $rejection_excuse
 * @property Carbon|null $actual_finished_date
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'santri_id',
    'is_sick',
    'is_home',
    'service_type_id',
    'santri_permission_type_id',
    'note_necessity',
    'start_date',
    'last_date',
    'effective_end_date',
    'tp_to_p_date',
    'applicant_name',
    'applicant_family_status',
    'applicant_phone_number',
    'is_due',
    'regulation_status',
    'permission_status',
    'rejection_excuse',
    'actual_finished_date',
])]
/**
 * @use HasFactory<SantriPermissionFactory>
 */
class SantriPermission extends Model
{
    /** @use HasFactory<SantriPermissionFactory> */
    use SoftDeletes, HasFactory;

    protected function casts(): array
    {
        return [
            'is_sick' => 'boolean',
            'is_home' => 'boolean',
            'start_date' => 'date',
            'last_date' => 'date',
            'effective_end_date' => 'date',
            'tp_to_p_date' => 'date',
            'is_due' => 'boolean',
            'regulation_status' => RegulationStatus::class,
            'permission_status' => 'boolean',
            'actual_finished_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Santri, $this>
     */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class);
    }

    /**
     * @return BelongsTo<ServiceType, $this>
     */
    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }

    /**
     * @return BelongsTo<SantriPermissionType, $this>
     */
    public function permissionType(): BelongsTo
    {
        return $this->belongsTo(SantriPermissionType::class, 'santri_permission_type_id');
    }

    /**
     * @return BelongsToMany<Anamnesia, $this, PermissionAnamnesia, 'pivot'>
     */
    public function anamnesias(): BelongsToMany
    {
        return $this->belongsToMany(Anamnesia::class, 'permission_anamnesias')
            ->using(PermissionAnamnesia::class)
            ->withPivot(['id', 'notes'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<PermissionExtension, $this>
     */
    public function extensions(): HasMany
    {
        return $this->hasMany(PermissionExtension::class)->orderBy('renewal_cycle');
    }

    /**
     * @return HasOne<PermissionExtension, $this>
     */
    public function latestExtension(): HasOne
    {
        return $this->hasOne(PermissionExtension::class)->latestOfMany('renewal_cycle');
    }

    /**
     * @return HasMany<SantriViolation, $this>
     */
    public function violations(): HasMany
    {
        return $this->hasMany(SantriViolation::class);
    }

    /**
     * @return HasMany<PermissionLetter, $this>
     */
    public function letters(): HasMany
    {
        return $this->hasMany(PermissionLetter::class);
    }

    public function normalizedRegulationStatus(): string
    {
        $status = $this->regulation_status;

        if ($status instanceof \BackedEnum) {
            return strtolower(trim((string) $status->value));
        }

        if (is_object($status) && isset($status->value)) {
            return strtolower(trim((string) $status->value));
        }

        return strtolower(trim((string) $status));
    }

    public function isFinished(): bool
    {
        return (bool) $this->permission_status
            || $this->actual_finished_date !== null
            || $this->normalizedRegulationStatus() === 'selesai';
    }

    public function isEffectivelyActive(): bool
    {
        if ($this->isFinished() || $this->is_due) {
            return false;
        }

        if ($this->normalizedRegulationStatus() !== 'aktif') {
            return false;
        }

        $effectiveEnd = $this->effective_end_date ?? $this->last_date;
        if ($effectiveEnd !== null && now()->startOfDay()->greaterThan($effectiveEnd->copy()->startOfDay())) {
            return false;
        }

        return true;
    }
}
