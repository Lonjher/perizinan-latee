<?php

namespace App\Livewire\Forms;

use App\Enums\RegulationStatus;
use App\Enums\ViolationType;
use App\Models\SantriPermission;
use App\Services\SantriPermissionService;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Spatie\Enum\Laravel\Rules\EnumRule;

class FinishSantriPermissionForm extends Form
{
    public ?string $actual_finished_date = null;

    public ?string $regulation_status = null;

    public ?string $violation_type = null;

    public ?bool $is_exemption = null;

    public ?string $exemption_excuse = null;

    public function initFromPermission(SantriPermission $permission): void
    {
        $this->actual_finished_date = now()->toDateString();
        $this->regulation_status = (string) $permission->regulation_status->value;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'actual_finished_date' => ['required', 'date'],
            'regulation_status' => ['nullable', new EnumRule(RegulationStatus::class)],
            'violation_type' => ['nullable', new EnumRule(ViolationType::class)],
            'is_exemption' => ['nullable', 'boolean'],
            'exemption_excuse' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf(fn () => filter_var($this->is_exemption, FILTER_VALIDATE_BOOLEAN)),
            ],
        ];
    }

    public function submit(SantriPermission $permission, SantriPermissionService $service): SantriPermission
    {
        $rules = $this->rules();
        $rules['actual_finished_date'][] = 'after_or_equal:' . $permission->start_date->toDateString();

        $this->validate($rules);

        $updatedPermission = $service->finishPermission(
            $permission,
            $this->actual_finished_date
        );

        if ($this->regulation_status !== null && $this->regulation_status !== '') {
            $updatedPermission->update([
                'regulation_status' => RegulationStatus::from($this->regulation_status),
            ]);
        }

        if ($this->is_exemption !== null || $this->exemption_excuse !== null) {
            $updatedPermission->violations()
                ->latest('id')
                ->first()?->update([
                    'is_exemption' => $this->is_exemption,
                    'exemption_excuse' => $this->exemption_excuse,
                ]);
        }

        $this->reset();

        return $updatedPermission->fresh(['violations']);
    }
}
