<?php

namespace App\Http\Requests;

use App\Enums\RegulationStatus;
use App\Enums\ViolationType;
use App\Models\PermissionExtension;
use App\Models\SantriPermission;
use Illuminate\Foundation\Http\FormRequest;
use Spatie\Enum\Laravel\Enum;
use Spatie\Enum\Laravel\Http\Requests\TransformsEnums;
use Spatie\Enum\Laravel\Rules\EnumRule;

class StorePermissionExtensionRequest extends FormRequest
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

        /** @var SantriPermission|null $permission */
        $permission = $this->route('permission');

        return $user->can('create', [PermissionExtension::class, $permission]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var SantriPermission|null $permission */
        $permission = $this->route('permission');
        $currentDeadline = $permission instanceof SantriPermission
            ? ($permission->effective_end_date ?? $permission->last_date)
            : null;

        $newDeadlineRules = ['required', 'date'];
        if ($currentDeadline !== null) {
            $newDeadlineRules[] = 'after_or_equal:'.$currentDeadline->toDateString();
        }

        return [
            'last_new_permission_date' => $newDeadlineRules,
            'submitted_at' => ['nullable', 'date'],
            'applicant_name' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:255'],
            'submission_method' => ['required', 'string', 'max:100'],
            'attachment' => ['nullable', 'string', 'max:255'],
            'regulation_status' => ['nullable', new EnumRule(RegulationStatus::class)],
            'violation_type' => ['nullable', new EnumRule(ViolationType::class)],
            'exemption_excuse' => ['nullable', 'string', 'max:255'],
        ];
    }
}