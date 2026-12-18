<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name'])]
class Anamnesia extends Model
{
    use SoftDeletes;

    /**
     * @return BelongsToMany<SantriPermission, $this, PermissionAnamnesia, 'pivot'>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(SantriPermission::class, 'permission_anamnesias')
            ->using(PermissionAnamnesia::class)
            ->withPivot(['id', 'notes'])
            ->withTimestamps();
    }
}
