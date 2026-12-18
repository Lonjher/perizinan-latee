<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\FormalInstitutionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string|null $logo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'slug', 'description', 'logo'])]
class FormalInstitution extends Model
{
    /** @use HasFactory<FormalInstitutionFactory> */
    use SoftDeletes, HasFactory;

    /**
     * @return HasMany<FormalInstitutionClass, $this>
     */
    public function classes(): HasMany
    {
        return $this->hasMany(FormalInstitutionClass::class);
    }

    /**
     * @return HasMany<PermissionLetter, $this>
     */
    public function permissionLetters(): HasMany
    {
        return $this->hasMany(PermissionLetter::class);
    }
}
