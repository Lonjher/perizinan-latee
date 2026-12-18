<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name'])]
class SantriPermissionType extends Model
{
    use SoftDeletes;

    /**
     * @return HasMany<SantriPermission, $this>
     */
    public function santriPermissions(): HasMany
    {
        return $this->hasMany(SantriPermission::class);
    }
}
