<?php

namespace Database\Factories;

use App\Models\Area;
use App\Models\FormalInstitutionClass;
use App\Models\Santri;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Santri>
 */
class SantriFactory extends Factory
{
    protected $model = Santri::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'nis' => fake()->unique()->numerify('##########'),
            'birth_place' => fake()->city(),
            'birth_date' => fake()->dateTimeBetween('-19 years', '-12 years')->format('Y-m-d'),
            'formal_institution_class_id' => FormalInstitutionClass::factory(),
            'area_id' => Area::factory(),
            'room_number' => (string) fake()->numberBetween(1, 30),
            'parent_name' => fake()->name(),
            'parent_phone_number' => fake()->numerify('08##########'),
            'status' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => false,
        ]);
    }
}