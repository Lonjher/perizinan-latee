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
    use TransformsEnums;

    /**
     * @return array<string, class-string>
     */
    protected function getEnumsToTransform(): array
    {
        return [
            'regulation_status' => RegulationStatus::class,
            'violation_type' => ViolationType::class,
        ];
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var SantriPermission|null $permission */
        $permission = $this->route('permission');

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
