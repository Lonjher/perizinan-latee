<?php

namespace App\Livewire\Forms;

use App\Models\FormalInstitution;
use App\Models\PermissionLetter;
use App\Models\SantriPermission;
use App\Services\PermissionLetterService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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

        try {
            if ($this->letter) {
                $record = $service->updateLetter($this->letter, $validated);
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
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $key => $messages) {
                $errors['form.'.$key] = $messages;
            }
            throw ValidationException::withMessages($errors);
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
