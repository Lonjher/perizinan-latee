<?php

namespace Tests\Feature\Master;

use App\Enums\RegulationStatus;
use App\Enums\ViolationType;
use App\Models\PermissionExtension;
use App\Models\Santri;
use App\Models\SantriPermission;
use App\Models\SantriViolation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SantriHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_santri_row_opens_one_year_permission_history_with_extensions_and_violation_statuses(): void
    {
        CarbonImmutable::setTestNow('2027-01-01');

        $santri = Santri::factory()->create();
        $permission = SantriPermission::factory()->create([
            'santri_id' => $santri->id,
            'start_date' => '2026-06-01',
            'last_date' => '2026-06-05',
            'effective_end_date' => '2026-06-10',
            'regulation_status' => RegulationStatus::SELESAI(),
        ]);
        PermissionExtension::factory()->create([
            'santri_permission_id' => $permission->id,
            'last_previous_permission_date' => '2026-06-05',
            'last_new_permission_date' => '2026-06-10',
            'reason' => 'Perpanjangan dalam periode',
        ]);
        SantriViolation::factory()->create([
            'santri_permission_id' => $permission->id,
            'santri_id' => $santri->id,
            'violation_type' => ViolationType::LAMBAT_KEMBALI(),
            'is_verified' => false,
        ]);
        SantriViolation::factory()->create([
            'santri_permission_id' => $permission->id,
            'santri_id' => $santri->id,
            'violation_type' => ViolationType::LAMBAT_PERPANJANG(),
            'is_verified' => true,
            'is_exemption' => true,
        ]);

        $oldPermission = SantriPermission::factory()->create([
            'santri_id' => $santri->id,
            'start_date' => '2024-12-31',
            'last_date' => '2025-01-02',
            'effective_end_date' => '2025-01-02',
            'regulation_status' => RegulationStatus::SELESAI(),
        ]);
        PermissionExtension::factory()->create([
            'santri_permission_id' => $oldPermission->id,
            'reason' => 'Di luar periode',
        ]);
        $futurePermission = SantriPermission::factory()->create([
            'santri_id' => $santri->id,
            'start_date' => '2028-01-01',
            'last_date' => '2028-01-05',
            'effective_end_date' => '2028-01-05',
            'regulation_status' => RegulationStatus::DIJADWALKAN(),
        ]);
        PermissionExtension::factory()->create([
            'santri_permission_id' => $futurePermission->id,
            'reason' => 'Belum dimulai',
        ]);

        Livewire::test('pages::master.santris.index')
            ->assertSee('No')
            ->assertSee($santri->nis)
            ->call('openHistory', $santri->id)
            ->assertSet('showHistoryModal', true)
            ->assertSee($santri->name)
            ->assertSee('Perpanjangan dalam periode')
            ->assertSee('Lambat Kembali')
            ->assertSee('Lambat Perpanjang')
            ->assertSee('Belum diverifikasi')
            ->assertSee('Dispensasi')
            ->assertDontSee('Di luar periode')
            ->assertDontSee('Belum dimulai');
    }
}
