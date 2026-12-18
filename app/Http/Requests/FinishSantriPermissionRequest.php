<?php

namespace App\Http\Requests;

use App\Enums\RegulationStatus;
use App\Enums\ViolationType;
use App\Models\SantriPermission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Enum\Laravel\Http\Requests\TransformsEnums;
use Spatie\Enum\Laravel\Rules\EnumRule;

class FinishSantriPermissionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->filled('regulation_status') && is_string($this->input('regulation_status'))) {
            $status = RegulationStatus::tryFrom($this->input('regulation_status'));
            if ($status !== null) {
                $merge['regulation_status'] = $status->value;
            }
        }

        if ($this->filled('violation_type') && is_string($this->input('violation_type'))) {
            $violation = ViolationType::tryFrom($this->input('violation_type'));
            if ($violation !== null) {
                $merge['violation_type'] = $violation->value;
            }
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    private function resolvePermission(): ?SantriPermission
    {
        $permission = $this->route('permission');

        if ($permission instanceof SantriPermission) {
            return $permission;
        }

        if (is_scalar($permission)) {
            return SantriPermission::query()->find($permission);
        }

        return null;
    }

    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $permission = $this->resolvePermission();
        if (! $permission instanceof SantriPermission) {
            return false;
        }

        return $user->can('finish', $permission);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $permission = $this->resolvePermission();

        $finishedRules = ['required', 'date'];
        if ($permission?->start_date !== null) {
            $finishedRules[] = 'after_or_equal:'.$permission->start_date->toDateString();
        }

        return [
            'actual_finished_date' => $finishedRules,
            'regulation_status' => ['nullable', new EnumRule(RegulationStatus::class)],
            'violation_type' => ['nullable', new EnumRule(ViolationType::class)],
            'is_exemption' => ['nullable', 'boolean'],
            'exemption_excuse' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf(fn () => filter_var($this->input('is_exemption', false), FILTER_VALIDATE_BOOLEAN)),
            ],
        ];
    }
}
