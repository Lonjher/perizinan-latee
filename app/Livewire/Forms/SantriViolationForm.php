<?php

namespace App\Livewire\Forms;

use App\Enums\ViolationType;
use App\Models\SantriViolation;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Spatie\Enum\Laravel\Rules\EnumRule;

class SantriViolationForm extends Form
{
    public ?SantriViolation $violation = null;

    public ?int $santri_permission_id = null;

    public ?int $santri_id = null;

    public ?int $permission_extension_id = null;

    public string $violation_type = 'lambat_kembali';

    public ?bool $is_exemption = null;

    public ?string $exemption_excuse = null;

    public ?int $day_count = null;

    public bool $is_verified = false;

    public function setViolation(SantriViolation $violation): void
    {
        $this->violation = $violation;
        $this->santri_permission_id = $violation->santri_permission_id;
        $this->santri_id = $violation->santri_id;
        $this->permission_extension_id = $violation->permission_extension_id;
        $this->violation_type = (string) $violation->violation_type->value;
        $this->is_exemption = $violation->is_exemption;
        $this->exemption_excuse = $violation->exemption_excuse;
        $this->day_count = $violation->day_count;
        $this->is_verified = (bool) $violation->is_verified;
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
            'santri_id' => [
                'required',
                'integer',
                Rule::exists('santris', 'id')->whereNull('deleted_at'),
            ],
            'permission_extension_id' => [
                'nullable',
                'integer',
                Rule::exists('permission_extensions', 'id')->whereNull('deleted_at'),
            ],
            'violation_type' => [
                'required',
                new EnumRule(ViolationType::class),
            ],
            'is_exemption' => ['nullable', 'boolean'],
            'exemption_excuse' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf(fn () => filter_var($this->is_exemption, FILTER_VALIDATE_BOOLEAN)),
            ],
            'day_count' => ['nullable', 'integer', 'min:0'],
            'is_verified' => ['required', 'boolean'],
        ];
    }

    public function save(): SantriViolation
    {
        $validated = $this->validate();

        $payload = [
            'santri_permission_id' => $validated['santri_permission_id'],
            'santri_id' => $validated['santri_id'],
            'permission_extension_id' => $validated['permission_extension_id'] ?? null,
            'violation_type' => ViolationType::from($validated['violation_type']),
            'is_exemption' => $validated['is_exemption'] ?? null,
            'exemption_excuse' => $validated['exemption_excuse'] ?? null,
            'day_count' => $validated['day_count'] ?? null,
            'is_verified' => (bool) $validated['is_verified'],
            'verified_at' => (bool) $validated['is_verified']
                ? ($this->violation->verified_at ?? now())
                : null,
        ];

        if ($this->violation) {
            $this->violation->update($payload);
            $record = $this->violation->fresh();
        } else {
            $record = SantriViolation::create($payload);
        }

        $this->reset();

        return $record;
    }

    public function delete(?SantriViolation $violation = null): void
    {
        $target = $violation ?? $this->violation;
        if (! $target) {
            return;
        }

        $target->delete();

        if ($this->violation?->is($target)) {
            $this->reset();
        }
    }
}
