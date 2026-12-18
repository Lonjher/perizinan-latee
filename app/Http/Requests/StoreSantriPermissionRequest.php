<?php

namespace App\Http\Requests;

use App\Enums\RegulationStatus;
use App\Models\SantriPermission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Enum\Laravel\Enum;
use Spatie\Enum\Laravel\Http\Requests\TransformsEnums;
use Spatie\Enum\Laravel\Rules\EnumRule;

class StoreSantriPermissionRequest extends FormRequest
{
    use TransformsEnums;

    /**
    * @return array<string, class-string<Enum>>
    */
    protected function getEnumsToTransform(): array
    {
        return [
            'regulation_status' => RegulationStatus::class,
        ];
    }

    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        return $user->can('create', SantriPermission::class);
    }

    protected function prepareForValidation(): void
    {
        $isSick = filter_var($this->input('is_sick', false), FILTER_VALIDATE_BOOLEAN);

        if (! $isSick) {
            $this->merge([
                'service_type_id' => null,
                'anamnesias' => [],
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isSick = filter_var($this->input('is_sick', false), FILTER_VALIDATE_BOOLEAN);

        return [
            'santri_id' => [
                'required',
                'integer',
                Rule::exists('santris', 'id')->whereNull('deleted_at'),
            ],
            'is_sick' => ['required', 'boolean'],
            'is_home' => ['required', 'boolean'],
            'service_type_id' => [
                $isSick ? 'required' : 'nullable',
                'integer',
                Rule::exists('service_types', 'id')
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
            'santri_permission_type_id' => [
                'nullable',
                'integer',
                Rule::exists('santri_permission_types', 'id')->whereNull('deleted_at'),
            ],
            'note_necessity' => ['nullable', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'last_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'tp_to_p_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'applicant_name' => ['nullable', 'string', 'max:255'],
            'applicant_family_status' => ['nullable', 'string', 'max:100'],
            'applicant_phone_number' => ['nullable', 'string', 'max:30'],
            'regulation_status' => [
                'nullable',
                new EnumRule(RegulationStatus::class),
            ],
            'rejection_excuse' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf(fn () => (string) $this->input('regulation_status') === RegulationStatus::DITOLAK()->value),
            ],
            'anamnesias' => [
                $isSick ? 'required' : 'nullable',
                'array',
                $isSick ? 'min:1' : 'max:0',
            ],
            'anamnesias.*.anamnesia_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('anamnesias', 'id')->whereNull('deleted_at'),
            ],
            'anamnesias.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
