<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\SantriFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name
 * @property string $nis
 * @property string $birth_place
 * @property Carbon $birth_date
 * @property string|null $address
 * @property int $formal_institution_class_id
 * @property int $area_id
 * @property string $room_number
 * @property string|null $parent_name
 * @property string|null $parent_phone_number
 * @property bool $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'name',
    'nis',
    'birth_place',
    'birth_date',
    'address',
    'formal_institution_class_id',
    'area_id',
    'room_number',
    'parent_name',
    'parent_phone_number',
    'status',
])] 
/**
 * @use HasFactory<SantriFactory>
 */
class Santri extends Model
{
    /** @use HasFactory<SantriFactory> */
    use SoftDeletes, HasFactory;

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'status' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<FormalInstitutionClass, $this>
     */
    public function formalInstitutionClass(): BelongsTo
    {
        return $this->belongsTo(FormalInstitutionClass::class);
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * @return HasMany<SantriPermission, $this>
     */
    public function permissions(): HasMany
    {
        return $this->hasMany(SantriPermission::class);
    }

    /**
     * @return HasMany<SantriViolation, $this>
     */
    public function violations(): HasMany
    {
        return $this->hasMany(SantriViolation::class);
    }
}
