<?php

namespace App\Livewire\Forms;

use App\Models\SantriPermissionType;
use Illuminate\Validation\Rule;
use Livewire\Form;

class SantriPermissionTypeForm extends Form
{
    public ?SantriPermissionType $permissionType = null;

    public string $name = '';

    public function setPermissionType(SantriPermissionType $permissionType): void
    {
        $this->permissionType = $permissionType;
        $this->name = $permissionType->name;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('santri_permission_types', 'name')
                    ->ignore($this->permissionType?->getKey())
                    ->whereNull('deleted_at'),
            ],
        ];
    }

    public function save(): SantriPermissionType
    {
        $validated = $this->validate();

        $record = $this->permissionType
            ? tap($this->permissionType)->update($validated)->fresh()
            : SantriPermissionType::create($validated);

        $this->reset();

        return $record;
    }

    public function delete(?SantriPermissionType $permissionType = null): void
    {
        $target = $permissionType ?? $this->permissionType;
        if (! $target) {
            return;
        }

        $target->delete();

        if ($this->permissionType?->is($target)) {
            $this->reset();
        }
    }
}
