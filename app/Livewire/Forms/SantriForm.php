<?php

namespace App\Livewire\Forms;

use App\Models\Santri;
use Illuminate\Validation\Rule;
use Livewire\Form;

class SantriForm extends Form
{
    public ?Santri $santri = null;

    public string $name = '';

    public string $nis = '';

    public string $birth_place = '';

    public ?string $birth_date = null;

    public ?int $formal_institution_class_id = null;

    public ?int $area_id = null;

    public string $room_number = '';

    public ?string $parent_name = null;

    public ?string $parent_phone_number = null;

    public bool $status = true;

    public function setSantri(Santri $santri): void
    {
        $this->santri = $santri;
        $this->name = $santri->name;
        $this->nis = $santri->nis;
        $this->birth_place = $santri->birth_place;
        $this->birth_date = $santri->birth_date->toDateString();
        $this->formal_institution_class_id = $santri->formal_institution_class_id;
        $this->area_id = $santri->area_id;
        $this->room_number = $santri->room_number;
        $this->parent_name = $santri->parent_name;
        $this->parent_phone_number = $santri->parent_phone_number;
        $this->status = (bool) $santri->status;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'nis' => [
                'required',
                'string',
                'max:100',
                Rule::unique('santris', 'nis')
                    ->ignore($this->santri?->getKey())
                    ->whereNull('deleted_at'),
            ],
            'birth_place' => ['required', 'string', 'max:255'],
            'birth_date' => ['required', 'date'],
            'formal_institution_class_id' => [
                'required',
                'integer',
                Rule::exists('formal_institution_classes', 'id')->whereNull('deleted_at'),
            ],
            'area_id' => [
                'required',
                'integer',
                Rule::exists('areas', 'id')->whereNull('deleted_at'),
            ],
            'room_number' => ['required', 'string', 'max:100'],
            'parent_name' => ['nullable', 'string', 'max:255'],
            'parent_phone_number' => ['nullable', 'string', 'max:30'],
            'status' => ['required', 'boolean'],
        ];
    }

    public function save(): Santri
    {
        $validated = $this->validate();

        if ($this->santri) {
            $this->santri->update($validated);
            $record = $this->santri->fresh();
        } else {
            $record = Santri::create($validated);
        }

        $this->reset();

        return $record;
    }

    public function delete(?Santri $santri = null): void
    {
        $target = $santri ?? $this->santri;
        if (! $target) {
            return;
        }

        $target->delete();

        if ($this->santri?->is($target)) {
            $this->reset();
        }
    }
}
