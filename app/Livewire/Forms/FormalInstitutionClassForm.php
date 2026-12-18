<?php

namespace App\Livewire\Forms;

use App\Models\FormalInstitutionClass;
use Illuminate\Validation\Rule;
use Livewire\Form;

class FormalInstitutionClassForm extends Form
{
    public ?FormalInstitutionClass $institutionClass = null;

    public string $name = '';

    public ?int $formal_institution_id = null;

    public function setInstitutionClass(FormalInstitutionClass $institutionClass): void
    {
        $this->institutionClass = $institutionClass;
        $this->name = $institutionClass->name;
        $this->formal_institution_id = $institutionClass->formal_institution_id;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'formal_institution_id' => [
                'required',
                'integer',
                Rule::exists('formal_institutions', 'id')->whereNull('deleted_at'),
            ],
        ];
    }

    public function save(): FormalInstitutionClass
    {
        $validated = $this->validate();

        $record = $this->institutionClass
            ? tap($this->institutionClass)->update($validated)->fresh()
            : FormalInstitutionClass::create($validated);

        $this->reset();

        return $record;
    }

    public function delete(?FormalInstitutionClass $institutionClass = null): void
    {
        $target = $institutionClass ?? $this->institutionClass;
        if (! $target) {
            return;
        }

        $target->delete();

        if ($this->institutionClass?->is($target)) {
            $this->reset();
        }
    }
}
