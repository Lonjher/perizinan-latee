<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\PermissionLetterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $santri_permission_id
 * @property int $formal_institution_id
 * @property Carbon $effective_date
 * @property string $verification_token
 * @property bool $status
 * @property int $print_count
 * @property Carbon|null $last_printed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'santri_permission_id',
    'formal_institution_id',
    'effective_date',
    'verification_token',
    'status',
    'print_count',
    'last_printed_at',
])]
class PermissionLetter extends Model
{
    /** @use HasFactory<PermissionLetterFactory> */
    use SoftDeletes, HasFactory;

    protected function casts(): array
    {
        return [
            'effective_date' => 'date',
            'status' => 'boolean',
            'print_count' => 'integer',
            'last_printed_at' => 'datetime',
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
     * @return BelongsTo<FormalInstitution, $this>
     */
    public function formalInstitution(): BelongsTo
    {
        return $this->belongsTo(FormalInstitution::class);
    }

    /**
     * Validitas surat tidak hanya bergantung pada permission_letters.status,
     * tetapi juga memeriksa status aktual perizinan induknya.
     */
    public function isCurrentlyValid(): bool
    {
        if (! $this->status) {
            return false;
        }

        $permission = $this->permission;
        if (! $permission) {
            return false;
        }

        return $permission->isEffectivelyActive();
    }
}
