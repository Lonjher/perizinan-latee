<?php

namespace Database\Factories;

use App\Enums\RegulationStatus;
use App\Models\Santri;
use App\Models\SantriPermission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SantriPermission>
 */
class SantriPermissionFactory extends Factory
{
    protected $model = SantriPermission::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startDate = now()->toDateString();
        $lastDate = now()->addDays(3)->toDateString();

        return [
            'santri_id' => Santri::factory(),
            'is_sick' => false,
            'start_date' => $startDate,
            'last_date' => $lastDate,
            'effective_end_date' => $lastDate,
            'regulation_status' => RegulationStatus::AKTIF(),
            'is_due' => false,
            'actual_finished_date' => null,
        ];
    }
}