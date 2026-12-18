<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $id
 * @property int $santri_permission_id
 * @property int $anamnesia_id
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['santri_permission_id', 'anamnesia_id', 'notes'])]
class PermissionAnamnesia extends Pivot
{
    public $incrementing = true;

    protected $table = 'permission_anamnesias';

    /**
     * @return BelongsTo<SantriPermission, $this>
     */
    public function permission(): BelongsTo
    {
        return $this->belongsTo(SantriPermission::class, 'santri_permission_id');
    }

    /**
     * @return BelongsTo<Anamnesia, $this>
     */
    public function anamnesia(): BelongsTo
    {
        return $this->belongsTo(Anamnesia::class);
    }
}
