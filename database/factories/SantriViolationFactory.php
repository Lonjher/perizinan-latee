<?php

namespace Database\Factories;

use App\Enums\ViolationType;
use App\Models\Santri;
use App\Models\SantriPermission;
use App\Models\SantriViolation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SantriViolation>
 */
class SantriViolationFactory extends Factory
{
    protected $model = SantriViolation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'santri_permission_id' => SantriPermission::factory(),
            'santri_id' => Santri::factory(),
            'permission_extension_id' => null,
            'violation_type' => ViolationType::LAMBAT_KEMBALI(),
            'day_count' => 1,
            'is_verified' => false,
        ];
    }
}