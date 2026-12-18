<?php

namespace App\Livewire\Forms;

use App\Models\ServiceType;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Form;

class ServiceTypeForm extends Form
{
    public ?ServiceType $serviceType = null;

    public string $name = '';

    public ?string $slug = null;

    public ?string $description = null;

    public bool $is_active = true;

    public function setServiceType(ServiceType $serviceType): void
    {
        $this->serviceType = $serviceType;
        $this->name = $serviceType->name;
        $this->slug = $serviceType->slug;
        $this->description = $serviceType->description;
        $this->is_active = (bool) $serviceType->is_active;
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
                Rule::unique('service_types', 'name')
                    ->ignore($this->serviceType?->getKey())
                    ->whereNull('deleted_at'),
            ],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('service_types', 'slug')
                    ->ignore($this->serviceType?->getKey())
                    ->whereNull('deleted_at'),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function save(): ServiceType
    {
        $validated = $this->validate();
        $validated['slug'] = filled($validated['slug'] ?? null)
            ? Str::slug($validated['slug'])
            : Str::slug($validated['name']);

        $record = $this->serviceType
            ? tap($this->serviceType)->update($validated)->fresh()
            : ServiceType::create($validated);

        $this->reset();

        return $record;
    }

    public function delete(?ServiceType $serviceType = null): void
    {
        $target = $serviceType ?? $this->serviceType;
        if (! $target) {
            return;
        }

        $target->delete();

        if ($this->serviceType?->is($target)) {
            $this->reset();
        }
    }
}
