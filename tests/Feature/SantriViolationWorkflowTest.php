<?php

namespace Tests\Feature;

use App\Enums\RegulationStatus;
use App\Exports\SantriViolationsExport;
use App\Models\PermissionExtension;
use App\Models\SantriPermission;
use App\Models\SantriViolation;
use App\Models\User;
use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SantriViolationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionRoleSeeder::class);
    }

    public function test_done_verification_requires_return_but_exemption_is_still_allowed(): void
    {
        $user = $this->makeKamtib();
        $permission = SantriPermission::factory()->create([
            'actual_finished_date' => null,
            'regulation_status' => RegulationStatus::AKTIF(),
        ]);
        $violation = $this->makeViolation($permission);

        Livewire::actingAs($user)
            ->test('pages::santri-violations.index')
            ->set('selectedViolationId', $violation->id)
            ->set('verifyDecision', 'done')
            ->call('submitVerification')
            ->assertHasErrors('verifyDecision');

        $this->assertFalse($violation->fresh()->is_verified);

        Livewire::actingAs($user)
            ->test('pages::santri-violations.index')
            ->set('selectedViolationId', $violation->id)
            ->set('verifyDecision', 'exemption')
            ->set('exemptionExcuse', 'Dispensasi disetujui')
            ->call('submitVerification')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('santri_violations', [
            'id' => $violation->id,
            'is_verified' => true,
            'is_exemption' => true,
            'exemption_excuse' => 'Dispensasi disetujui',
        ]);

        $returnedPermission = SantriPermission::factory()->create([
            'actual_finished_date' => now()->toDateString(),
        ]);
        $returnedViolation = $this->makeViolation($returnedPermission);

        Livewire::actingAs($user)
            ->test('pages::santri-violations.index')
            ->set('selectedViolationId', $returnedViolation->id)
            ->set('verifyDecision', 'done')
            ->call('submitVerification')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('santri_violations', [
            'id' => $returnedViolation->id,
            'is_verified' => true,
            'is_exemption' => false,
        ]);
    }

    public function test_verified_violation_can_be_rolled_back_by_kamtib(): void
    {
        $user = $this->makeKamtib();
        $permission = SantriPermission::factory()->create([
            'actual_finished_date' => now()->toDateString(),
        ]);
        $violation = $this->makeViolation($permission, [
            'is_verified' => true,
            'is_exemption' => true,
            'exemption_excuse' => 'Alasan dispensasi',
            'verified_at' => now(),
        ]);

        Livewire::actingAs($user)
            ->test('pages::santri-violations.index')
            ->call('rollbackVerification', $violation->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('santri_violations', [
            'id' => $violation->id,
            'is_verified' => false,
            'is_exemption' => null,
            'exemption_excuse' => null,
            'verified_at' => null,
        ]);
    }

    public function test_violation_export_has_one_santri_row_with_permission_and_violation_history(): void
    {
        $permission = SantriPermission::factory()->create([
            'last_date' => now()->subDays(2)->toDateString(),
            'effective_end_date' => now()->subDays(2)->toDateString(),
        ]);
        PermissionExtension::factory()->create([
            'santri_permission_id' => $permission->id,
            'renewal_cycle' => 1,
            'last_previous_permission_date' => now()->subDays(2)->toDateString(),
            'last_new_permission_date' => now()->subDay()->toDateString(),
        ]);
        $this->makeViolation($permission);
        $this->makeViolation($permission, [
            'is_verified' => true,
            'is_exemption' => false,
            'verified_at' => now(),
        ]);

        $export = new SantriViolationsExport(statusFilter: 'pending');
        $santris = $export->collection();

        $this->assertCount(1, $santris);
        $row = $export->map($santris->first());
        $this->assertSame($permission->santri->nis, $row[1]);
        $this->assertStringContainsString('Perpanjangan #1', $row[5]);
        $this->assertStringContainsString('Lambat Kembali', $row[6]);
        $this->assertStringContainsString('Menunggu verifikasi', $row[6]);
        $this->assertStringNotContainsString('Selesai', $row[6]);
    }

    public function test_permission_extensions_are_listed_once_per_permission_with_details_in_modal(): void
    {
        $user = $this->makeKamtib();
        $permission = SantriPermission::factory()->create();
        PermissionExtension::factory()->count(2)->sequence(
            ['renewal_cycle' => 1],
            ['renewal_cycle' => 2],
        )->create([
            'santri_permission_id' => $permission->id,
        ]);

        Livewire::actingAs($user)
            ->test('pages::permission-extensions.index')
            ->assertSee($permission->santri->name)
            ->assertSee('2 perpanjangan')
            ->call('openDetailModal', $permission->id)
            ->assertSee('Perpanjangan ke-1')
            ->assertSee('Perpanjangan ke-2');
    }

    private function makeKamtib(): User
    {
        $user = User::factory()->create();
        $user->assignRole('kamtib');

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeViolation(SantriPermission $permission, array $attributes = []): SantriViolation
    {
        return SantriViolation::factory()->create(array_merge([
            'santri_permission_id' => $permission->id,
            'santri_id' => $permission->santri_id,
        ], $attributes));
    }
}
