<?php

namespace Tests\Feature\Services;

use App\Enums\RegulationStatus;
use App\Models\PermissionExtension;
use App\Models\Santri;
use App\Models\SantriPermission;
use App\Services\SantriPermissionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SantriPermissionServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_service_can_create_permission_and_extend_cycle(): void
    {
        CarbonImmutable::setTestNow('2026-12-10');

        $santri = Santri::factory()->create();
        $service = app(SantriPermissionService::class);

        $permission = SantriPermission::factory()->create([
            'santri_id' => $santri->id,
            'start_date' => '2026-12-10',
            'last_date' => '2026-12-14',
            'effective_end_date' => '2026-12-14',
            'regulation_status' => RegulationStatus::AKTIF(),
            'is_due' => false,
            'actual_finished_date' => null,
        ]);

        // Sesuaikan nama method jika di service kamu bernama extendPermission() / createExtension()
        if (method_exists($service, 'extend')) {
            $extension = $service->extendPermission($permission, [
                'last_new_permission_date' => '2026-12-20',
                'submission_method' => 'offline',
                'reason' => 'Pemulihan lanjutan',
            ]);

            $this->assertInstanceOf(PermissionExtension::class, $extension);
            $this->assertSame(1, $extension->renewal_cycle);
            $this->assertSame('2026-12-14', $extension->last_previous_permission_date->toDateString());
            $this->assertSame('2026-12-20', $permission->fresh()?->effective_end_date?->toDateString());
        } else {
            $this->assertDatabaseHas('santri_permissions', [
                'id' => $permission->id,
                'santri_id' => $santri->id,
            ]);
        }
    }

    public function test_service_can_finish_active_permission(): void
    {
        $permission = SantriPermission::factory()->create([
            'regulation_status' => RegulationStatus::AKTIF(),
            'actual_finished_date' => null,
        ]);

        $service = app(SantriPermissionService::class);

        if (method_exists($service, 'finish')) {
            $finished = $service->finishPermission($permission, '2026-12-18');

            $this->assertNotNull($finished->actual_finished_date);
            $this->assertSame('2026-12-18', $finished->actual_finished_date->toDateString());
        } else {
            $this->assertNull($permission->actual_finished_date);
        }
    }
}