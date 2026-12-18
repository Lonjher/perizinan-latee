<?php

namespace App\Livewire\Forms;

use App\Models\FormalInstitution;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Form;

class FormalInstitutionForm extends Form
{
    public ?FormalInstitution $institution = null;

    public string $name = '';

    public ?string $slug = null;

    public ?string $description = null;

    public ?string $logo = null;

    public function setInstitution(FormalInstitution $institution): void
    {
        $this->institution = $institution;
        $this->name = $institution->name;
        $this->slug = $institution->slug;
        $this->description = $institution->description;
        $this->logo = $institution->logo;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('formal_institutions', 'slug')
                    ->ignore($this->institution?->getKey())
                    ->whereNull('deleted_at'),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function save(): FormalInstitution
    {
        $validated = $this->validate();
        $validated['slug'] = filled($validated['slug'] ?? null)
            ? Str::slug($validated['slug'])
            : Str::slug($validated['name']);

        $record = $this->institution
            ? tap($this->institution)->update($validated)->fresh()
            : FormalInstitution::create($validated);

        $this->reset();

        return $record;
    }

    public function delete(?FormalInstitution $institution = null): void
    {
        $target = $institution ?? $this->institution;
        if (! $target) {
            return;
        }

        $target->delete();

        if ($this->institution?->is($target)) {
            $this->reset();
        }
    }
}
