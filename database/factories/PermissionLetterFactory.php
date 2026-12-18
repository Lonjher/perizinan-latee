<?php

namespace Database\Factories;

use App\Models\FormalInstitution;
use App\Models\PermissionLetter;
use App\Models\SantriPermission;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PermissionLetter>
 */
class PermissionLetterFactory extends Factory
{
    protected $model = PermissionLetter::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'santri_permission_id' => SantriPermission::factory(),
            'formal_institution_id' => FormalInstitution::factory(),
            'effective_date' => now()->toDateString(),
            'verification_token' => (string) Str::uuid(),
            'print_count' => 0,
        ];
    }
}