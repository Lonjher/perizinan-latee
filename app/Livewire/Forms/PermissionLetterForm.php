<?php

namespace App\Livewire\Forms;

use App\Models\FormalInstitution;
use App\Models\PermissionLetter;
use App\Models\SantriPermission;
use App\Services\PermissionLetterService;
use Illuminate\Validation\Rule;
use Livewire\Form;

class PermissionLetterForm extends Form
{
    public ?PermissionLetter $letter = null;

    public ?int $santri_permission_id = null;

    public ?int $formal_institution_id = null;

    public ?string $effective_date = null;

    public bool $status = true;

    public function setLetter(PermissionLetter $letter): void
    {
        $this->letter = $letter;
        $this->santri_permission_id = $letter->santri_permission_id;
        $this->formal_institution_id = $letter->formal_institution_id;
        $this->effective_date = $letter->effective_date->toDateString();
        $this->status = (bool) $letter->status;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'santri_permission_id' => [
                'required',
                'integer',
                Rule::exists('santri_permissions', 'id')->whereNull('deleted_at'),
            ],
            'formal_institution_id' => [
                'required',
                'integer',
                Rule::exists('formal_institutions', 'id')->whereNull('deleted_at'),
            ],
            'effective_date' => ['required', 'date'],
            'status' => ['required', 'boolean'],
        ];
    }

    public function save(PermissionLetterService $service): PermissionLetter
    {
        $validated = $this->validate();

        if ($this->letter) {
            $this->letter->update([
                'santri_permission_id' => $validated['santri_permission_id'],
                'formal_institution_id' => $validated['formal_institution_id'],
                'effective_date' => $validated['effective_date'],
                'status' => $validated['status'],
            ]);
            $record = $this->letter->fresh(['permission', 'formalInstitution']);
        } else {
            /** @var SantriPermission $permission */
            $permission = SantriPermission::query()->findOrFail($validated['santri_permission_id']);

            /** @var FormalInstitution $institution */
            $institution = FormalInstitution::query()->findOrFail($validated['formal_institution_id']);

            $record = $service->issueLetter(
                $permission,
                $institution,
                $validated['effective_date'],
                (bool) $validated['status']
            );
        }

        $this->reset();

        return $record;
    }

    public function recordPrint(PermissionLetterService $service, ?PermissionLetter $letter = null): PermissionLetter
    {
        $target = $letter ?? $this->letter;
        abort_unless($target !== null, 404);

        return $service->recordPrint($target);
    }

    public function delete(?PermissionLetter $letter = null): void
    {
        $target = $letter ?? $this->letter;
        if (! $target) {
            return;
        }

        $target->delete();

        if ($this->letter?->is($target)) {
            $this->reset();
        }
    }
}
