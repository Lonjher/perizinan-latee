<?php

namespace Database\Factories;

use App\Models\PermissionExtension;
use App\Models\SantriPermission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PermissionExtension>
 */
class PermissionExtensionFactory extends Factory
{
    protected $model = PermissionExtension::class;

    private static int $sequence = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        self::$sequence++;
        $previousDate = now()->addDays(2)->toDateString();

        return [
            'santri_permission_id' => SantriPermission::factory(),
            'last_previous_permission_date' => $previousDate,
            'last_new_permission_date' => now()->addDays(5)->toDateString(),
            'applicant_name' => null,
            'reason' => null,
            'submission_method' => 'offline',
            'attachment' => null,
            'is_due' => false,
            'renewal_cycle' => self::$sequence,
        ];
    }

    public function cycle(int $renewalCycle): static
    {
        return $this->state(fn (array $attributes): array => [
            'renewal_cycle' => $renewalCycle,
        ]);
    }
}