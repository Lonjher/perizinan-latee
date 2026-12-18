<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\FormalInstitutionClassFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name
 * @property int $formal_institution_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'formal_institution_id'])]
class FormalInstitutionClass extends Model
{
    /** @use HasFactory<FormalInstitutionClassFactory> */
    use SoftDeletes, HasFactory;

    /**
     * @return BelongsTo<FormalInstitution, $this>
     */
    public function formalInstitution(): BelongsTo
    {
        return $this->belongsTo(FormalInstitution::class);
    }

    /**
     * @return HasMany<Santri, $this>
     */
    public function santris(): HasMany
    {
        return $this->hasMany(Santri::class);
    }
}
