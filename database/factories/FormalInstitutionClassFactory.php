<?php

namespace Database\Factories;

use App\Models\FormalInstitution;
use App\Models\FormalInstitutionClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FormalInstitutionClass>
 */
class FormalInstitutionClassFactory extends Factory
{
    protected $model = FormalInstitutionClass::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Kelas '.fake()->unique()->bothify('X#-?'),
            'formal_institution_id' => FormalInstitution::factory(),
        ];
    }
}