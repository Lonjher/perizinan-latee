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

        return $user->can('create', [PermissionExtension::class, $permission]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var SantriPermission|null $permission */
        $permission = $this->resolvePermission();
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