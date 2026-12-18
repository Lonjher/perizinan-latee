<?php

namespace App\Livewire\Forms;

use App\Models\Anamnesia;
use Illuminate\Validation\Rule;
use Livewire\Form;

class AnamnesiaForm extends Form
{
    public ?Anamnesia $anamnesia = null;

    public string $name = '';

    public function setAnamnesia(Anamnesia $anamnesia): void
    {
        $this->anamnesia = $anamnesia;
        $this->name = $anamnesia->name;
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
                Rule::unique('anamnesias', 'name')
                    ->ignore($this->anamnesia?->getKey())
                    ->whereNull('deleted_at'),
            ],
        ];
    }

    public function save(): Anamnesia
    {
        $validated = $this->validate();

        $record = $this->anamnesia
            ? tap($this->anamnesia)->update($validated)->fresh()
            : Anamnesia::create($validated);

        $this->reset();

        return $record;
    }

    public function delete(?Anamnesia $anamnesia = null): void
    {
        $target = $anamnesia ?? $this->anamnesia;
        if (! $target) {
            return;
        }

        $target->delete();

        if ($this->anamnesia?->is($target)) {
            $this->reset();
        }
    }
}
