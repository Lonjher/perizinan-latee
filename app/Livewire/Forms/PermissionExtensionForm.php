<?php

namespace App\Livewire\Forms;

use App\Enums\ViolationType;
use App\Models\PermissionExtension;
use App\Models\SantriPermission;
use App\Services\SantriPermissionService;
use Carbon\Carbon;
use Livewire\Form;
use Spatie\Enum\Laravel\Rules\EnumRule;

class PermissionExtensionForm extends Form
{
    public ?string $last_previous_permission_date = null;

    public ?string $last_new_permission_date = null;

    public ?string $submitted_at = null;

    public ?string $applicant_name = null;

    public ?string $reason = null;

    public string $submission_method = '';

    public ?string $attachment = null;

    public ?string $violation_type = null;

    public ?string $exemption_excuse = null;

    public function initFromPermission(SantriPermission $permission): void
    {
        $currentDeadline = ($permission->effective_end_date ?? $permission->last_date)?->toDateString();

        $this->last_previous_permission_date = $currentDeadline;
        $this->last_new_permission_date = $currentDeadline;
        $this->applicant_name = $permission->applicant_name;
        $this->submitted_at = now()->toDateString();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'last_previous_permission_date' => ['required', 'date'],
            'last_new_permission_date' => ['required', 'date'],
            'submitted_at' => ['nullable', 'date'],
            'applicant_name' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:255'],
            'submission_method' => ['required', 'string', 'max:255'],
            'attachment' => ['nullable', 'string', 'max:255'],
            'violation_type' => ['nullable', new EnumRule(ViolationType::class)],
            'exemption_excuse' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function store(SantriPermission $permission, SantriPermissionService $service): PermissionExtension
    {
        $currentDeadline = $permission->effective_end_date ?? $permission->last_date;

        $this->validate([
            ...$this->rules(),
            'last_new_permission_date' => [
                'required',
                'date',
                ...($currentDeadline !== null
                    ? ['after_or_equal:'.$currentDeadline->toDateString()]
                    : []),
            ],
        ]);

        $submittedAt = filled($this->submitted_at)
            ? Carbon::parse($this->submitted_at)
            : null;

        $extension = $service->extendPermission(
            $permission,
            [
                'last_previous_permission_date' => $this->last_previous_permission_date,
                'last_new_permission_date' => $this->last_new_permission_date,
                'applicant_name' => $this->applicant_name,
                'reason' => $this->reason,
                'submission_method' => $this->submission_method,
                'attachment' => $this->attachment,
            ],
            $submittedAt
        );

        $this->reset();

        return $extension;
    }
}