<?php

namespace Tests\Feature;

use App\Enums\RegulationStatus;
use App\Models\PermissionExtension;
use App\Models\PermissionLetter;
use App\Models\Santri;
use App\Models\SantriPermission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PermissionDateWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionRoleSeeder::class);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_kamtib_can_adjust_the_end_date_when_approving_a_permission(): void
    {
        CarbonImmutable::setTestNow('2026-12-18');
        $kamtib = $this->userWithRole('kamtib');
        $permission = SantriPermission::factory()->create([
            'is_sick' => true,
            'is_home' => true,
            'regulation_status' => RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB(),
            'last_date' => '2026-12-20',
            'effective_end_date' => '2026-12-20',
        ]);

        Livewire::actingAs($kamtib)
            ->test('permissions.detail')
            ->call('load', $permission->id)
            ->set('last_date', '2026-12-22')
            ->call('approve')
            ->assertHasNoErrors();

        $updatedPermission = $permission->fresh();
        $this->assertSame('2026-12-22', $updatedPermission?->last_date?->toDateString());
        $this->assertSame('2026-12-22', $updatedPermission?->effective_end_date?->toDateString());
        $this->assertTrue($updatedPermission?->regulation_status->equals(RegulationStatus::AKTIF()));
    }

    public function test_permissions_with_due_extensions_and_unextended_expiry_are_prioritized(): void
    {
        CarbonImmutable::setTestNow('2026-12-18');
        $admin = $this->userWithRole('admin');

        $dueExtension = SantriPermission::factory()->create([
            'regulation_status' => RegulationStatus::AKTIF(),
            'last_date' => '2026-12-16',
            'effective_end_date' => '2026-12-18',
        ]);
        $expired = SantriPermission::factory()->create([
            'regulation_status' => RegulationStatus::KADALUARSA(),
            'last_date' => '2026-12-15',
            'effective_end_date' => '2026-12-15',
        ]);
        $ordinary = SantriPermission::factory()->create([
            'regulation_status' => RegulationStatus::AKTIF(),
            'last_date' => '2026-12-22',
            'effective_end_date' => '2026-12-22',
        ]);

        PermissionExtension::factory()->create([
            'santri_permission_id' => $dueExtension->id,
            'last_previous_permission_date' => '2026-12-16',
            'last_new_permission_date' => '2026-12-18',
            'renewal_cycle' => 1,
        ]);

        $html = Livewire::actingAs($admin)
            ->test('pages::permissions.index')
            ->html();

        $dueName = $dueExtension->santri->name;
        $expiredName = $expired->santri->name;
        $ordinaryName = $ordinary->santri->name;

        $duePosition = strpos($html, $dueName);
        $expiredPosition = strpos($html, $expiredName);
        $ordinaryPosition = strpos($html, $ordinaryName);

        $this->assertNotFalse($duePosition);
        $this->assertNotFalse($expiredPosition);
        $this->assertNotFalse($ordinaryPosition);
        $this->assertTrue(
            $duePosition < $expiredPosition,
            "Expected due extension before expired: {$duePosition}, {$expiredPosition}, {$ordinaryPosition}"
        );
        $this->assertTrue(
            $expiredPosition < $ordinaryPosition,
            "Expected expired before ordinary: {$duePosition}, {$expiredPosition}, {$ordinaryPosition}"
        );
    }

    public function test_editing_latest_extension_adjusts_the_active_letter_effective_date(): void
    {
        CarbonImmutable::setTestNow('2026-12-18');
        $admin = $this->userWithRole('admin');
        $permission = SantriPermission::factory()->create([
            'last_date' => '2026-12-20',
            'effective_end_date' => '2026-12-20',
            'regulation_status' => RegulationStatus::AKTIF(),
        ]);
        $extension = PermissionExtension::factory()->create([
            'santri_permission_id' => $permission->id,
            'last_previous_permission_date' => '2026-12-20',
            'last_new_permission_date' => '2026-12-25',
            'renewal_cycle' => 1,
        ]);
        $letter = PermissionLetter::factory()->create([
            'santri_permission_id' => $permission->id,
            'effective_date' => '2026-12-10',
            'status' => true,
        ]);

        Livewire::actingAs($admin)
            ->test('permission-extensions.edit')
            ->call('load', $extension->id)
            ->set('last_new_permission_date', '2026-12-26')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('2026-12-18', $letter->fresh()?->effective_date?->toDateString());
        $this->assertTrue((bool) $letter->fresh()?->status);
    }

    public function test_permission_letters_can_be_filtered_by_print_status(): void
    {
        $admin = $this->userWithRole('admin');
        $printedSantri = Santri::factory()->create(['name' => 'Printed Santri']);
        $unprintedSantri = Santri::factory()->create(['name' => 'Unprinted Santri']);
        $printedPermission = SantriPermission::factory()->create(['santri_id' => $printedSantri->id]);
        $unprintedPermission = SantriPermission::factory()->create(['santri_id' => $unprintedSantri->id]);

        PermissionLetter::factory()->create([
            'santri_permission_id' => $printedPermission->id,
            'print_count' => 1,
        ]);
        PermissionLetter::factory()->create([
            'santri_permission_id' => $unprintedPermission->id,
            'print_count' => 0,
        ]);

        Livewire::actingAs($admin)
            ->test('pages::permission-letters.index')
            ->set('printFilter', 'printed')
            ->assertSee('Printed Santri')
            ->assertDontSee('Unprinted Santri')
            ->set('printFilter', 'unprinted')
            ->assertSee('Unprinted Santri')
            ->assertDontSee('Printed Santri');
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
