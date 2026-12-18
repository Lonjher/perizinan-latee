<?php

namespace App\Livewire\Forms;

use App\Models\Area;
use Illuminate\Validation\Rule;
use Livewire\Form;

class AreaForm extends Form
{
    public ?Area $area = null;

    public string $name = '';

    public int $room_count = 1;

    public function setArea(Area $area): void
    {
        $this->area = $area;
        $this->name = $area->name;
        $this->room_count = (int) $area->room_count;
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
                Rule::unique('areas', 'name')
                    ->ignore($this->area?->getKey())
                    ->whereNull('deleted_at'),
            ],
            'room_count' => ['required', 'integer', 'min:1'],
        ];
    }

    public function save(): Area
    {
        $validated = $this->validate();

        $record = $this->area
            ? tap($this->area)->update($validated)->fresh()
            : Area::create($validated);

        $this->reset();

        return $record;
    }

    public function delete(?Area $area = null): void
    {
        $target = $area ?? $this->area;
        if (! $target) {
            return;
        }

        $target->delete();

        if ($this->area?->is($target)) {
            $this->reset();
        }
    }
}
