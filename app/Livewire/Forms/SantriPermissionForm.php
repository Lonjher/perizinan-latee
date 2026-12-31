<?php

namespace App\Livewire\Forms;

use App\Enums\RegulationStatus;
use App\Models\SantriPermission;
use App\Services\SantriPermissionService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Form;
use Spatie\Enum\Laravel\Rules\EnumRule;
use InvalidArgumentException;

class SantriPermissionForm extends Form
{
    public ?int $santri_id = null;

    public bool $is_sick = false;

    public bool $is_home = false;

    public ?int $service_type_id = null;

    public ?int $santri_permission_type_id = null;

    public ?string $note_necessity = null;

    public ?string $start_date = null;

    public ?string $last_date = null;

    public ?string $tp_to_p_date = null;

    public ?string $applicant_name = null;

    public ?string $applicant_family_status = null;

    public ?string $applicant_phone_number = null;

    public string $regulation_status = 'menunggu_verifikasi_kamtib';

    public ?string $rejection_excuse = null;

    /**
     * @var array<int, array{anamnesia_id: int|string|null, notes: string|null}>
     */
    public array $anamnesias = [];

    public function updatedIsSick(bool $value): void
    {
        if (! $value) {
            $this->service_type_id = null;
            $this->anamnesias = [];
        } elseif (empty($this->anamnesias)) {
            $this->addAnamnesiaRow();
        }
    }

    public function addAnamnesiaRow(): void
    {
        $this->anamnesias[] = [
            'anamnesia_id' => null,
            'notes' => null,
        ];
    }

    public function removeAnamnesiaRow(int $index): void
    {
        unset($this->anamnesias[$index]);
        $this->anamnesias = array_values($this->anamnesias);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'santri_id' => [
                'required',
                'integer',
                Rule::exists('santris', 'id')->whereNull('deleted_at'),
            ],
            'is_sick' => ['required', 'boolean'],
            'is_home' => ['required', 'boolean'],
            'service_type_id' => [
                $this->is_sick ? 'required' : 'nullable',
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
                'required',
                new EnumRule(RegulationStatus::class),
            ],
            'rejection_excuse' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf(fn () => $this->regulation_status === RegulationStatus::DITOLAK()->value),
            ],
            'anamnesias' => [
                $this->is_sick ? 'required' : 'nullable',
                'array',
                $this->is_sick ? 'min:1' : 'max:0',
            ],
            'anamnesias.*.anamnesia_id' => [
                $this->is_sick ? 'required' : 'nullable',
                'integer',
                'distinct',
                Rule::exists('anamnesias', 'id')->whereNull('deleted_at'),
            ],
            'anamnesias.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function store(SantriPermissionService $service): SantriPermission
    {
        if (! $this->is_sick) {
            $this->service_type_id = null;
            $this->anamnesias = [];
        } else {
            $this->santri_permission_type_id = null;
        }

        $validated = $this->validate();

        if ($service->hasOngoingPermission((int) $validated['santri_id'])) {
            throw ValidationException::withMessages([
                'form.santri_id' => 'Santri ini masih memiliki perizinan aktif atau menunggu verifikasi.',
            ]);
        }

        $statusEnum = $service->resolveInitialRegulationStatus(
            (bool) $validated['is_home'],
            Carbon::parse((string) $validated['start_date'])->startOfDay(),
            (bool) $validated['is_sick']
        );

        $anamnesiaItems = $this->is_sick
            ? array_values(array_map(
                fn (array $row): array => [
                    'anamnesia_id' => (int) $row['anamnesia_id'],
                    'notes' => $row['notes'] ?? null,
                ],
                $validated['anamnesias'] ?? []
            ))
            : [];

        try {
            $permission = $service->createPermission(
                [
                    ...$validated,
                    'regulation_status' => $statusEnum,
                ],
                $anamnesiaItems
            );
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'form.santri_id' => $exception->getMessage(),
            ]);
        }

        $this->reset();

        return $permission;
    }
}
