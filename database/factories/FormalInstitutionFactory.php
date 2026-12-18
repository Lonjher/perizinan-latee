<?php

namespace Database\Factories;

use App\Models\FormalInstitution;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<FormalInstitution>
 */
class FormalInstitutionFactory extends Factory
{
    protected $model = FormalInstitution::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $inst_name = 'Lembaga '.fake()->unique()->bothify('???-##');
        return [
            'name' => $inst_name,
            'slug' => Str::replaceLast('','', $inst_name),
        ];
    }
}