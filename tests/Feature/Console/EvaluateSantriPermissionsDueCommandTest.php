<?php

namespace Tests\Feature\Console;

use App\Enums\RegulationStatus;
use App\Models\PermissionExtension;
use App\Models\PermissionLetter;
use App\Models\SantriPermission;
use App\Models\SantriViolation;
use App\Services\SantriPermissionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

class EvaluateSantriPermissionsDueCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_dry_run_does_not_mutate_due_flags_or_violations(): void
    {
        CarbonImmutable::setTestNow('2026-12-18');

        $overduePermission = SantriPermission::factory()->create([
            'effective_end_date' => '2026-12-15',
            'regulation_status' => RegulationStatus::AKTIF(),
            'is_due' => false,
            'actual_finished_date' => null,
        ]);

        /** @var PendingCommand $command */
        $command = $this->artisan('permissions:evaluate-due --dry-run');
        $command->assertExitCode(0)->run();

        $this->assertFalse((bool) $overduePermission->fresh()?->is_due);
        $this->assertTrue($overduePermission->fresh()?->regulation_status->equals(RegulationStatus::AKTIF()));
        $this->assertDatabaseCount('santri_violations', 0);
    }

    public function test_command_marks_overdue_permissions_and_upserts_violations_idempotently(): void
    {
        CarbonImmutable::setTestNow('2026-12-18');

        $overduePermission = SantriPermission::factory()->create([
            'effective_end_date' => '2026-12-15',
            'regulation_status' => RegulationStatus::AKTIF(),
            'is_due' => false,
            'actual_finished_date' => null,
        ]);

        $onTimePermission = SantriPermission::factory()->create([
            'effective_end_date' => '2026-12-22',
            'regulation_status' => RegulationStatus::AKTIF(),
            'is_due' => false,
            'actual_finished_date' => null,
        ]);

        PermissionExtension::factory()->create([
            'santri_permission_id' => $overduePermission->id,
            'last_previous_permission_date' => '2026-12-15',
            'last_new_permission_date' => '2026-12-17',
            'is_due' => false,
            'renewal_cycle' => 1,
        ]);

        /** @var PendingCommand $command */
        $command = $this->artisan('permissions:evaluate-due');
        $command->assertExitCode(0)->run();

        $this->assertTrue((bool) $overduePermission->fresh()?->is_due);
        $this->assertTrue($overduePermission->fresh()?->regulation_status->equals(RegulationStatus::KADALUARSA()));
        $this->assertTrue(app(SantriPermissionService::class)->hasOngoingPermission($overduePermission->santri_id));
        $this->assertFalse((bool) $onTimePermission->fresh()?->is_due);

        $firstCount = SantriViolation::query()
            ->where('santri_permission_id', $overduePermission->id)
            ->count();

        $this->assertGreaterThanOrEqual(1, $firstCount);

        // Jalankan ulang di tanggal yang sama: tidak boleh menggandakan pelanggaran
        $this->artisan('permissions:evaluate-due')
            ->assertExitCode(0);

        $secondCount = SantriViolation::query()
            ->where('santri_permission_id', $overduePermission->id)
            ->count();

        $this->assertSame($firstCount, $secondCount);
    }

    public function test_command_updates_day_count_for_already_expired_permissions(): void
    {
        CarbonImmutable::setTestNow('2026-12-16');

        $permission = SantriPermission::factory()->create([
            'effective_end_date' => '2026-12-15',
            'regulation_status' => RegulationStatus::AKTIF(),
            'is_due' => false,
            'actual_finished_date' => null,
        ]);

        $this->artisan('permissions:evaluate-due')->assertExitCode(0);

        $violation = SantriViolation::query()
            ->where('santri_permission_id', $permission->id)
            ->firstOrFail();
        $this->assertSame(1, $violation->day_count);

        CarbonImmutable::setTestNow('2026-12-17');
        $this->artisan('permissions:evaluate-due')->assertExitCode(0);

        $this->assertSame(2, $violation->fresh()?->day_count);
    }

    public function test_command_activates_scheduled_permissions_when_start_date_arrives(): void
    {
        CarbonImmutable::setTestNow('2026-12-18');

        $dueToActivate = SantriPermission::factory()->create([
            'start_date' => '2026-12-18',
            'effective_end_date' => '2026-12-21',
            'regulation_status' => RegulationStatus::DIJADWALKAN(),
            'actual_finished_date' => null,
        ]);

        $futureScheduled = SantriPermission::factory()->create([
            'start_date' => '2026-12-20',
            'effective_end_date' => '2026-12-23',
            'regulation_status' => RegulationStatus::DIJADWALKAN(),
            'actual_finished_date' => null,
        ]);

        // Dry-run tidak boleh mengubah status
        $this->artisan('permissions:evaluate-due --dry-run')->assertExitCode(0);
        $this->assertTrue($dueToActivate->fresh()?->regulation_status->equals(RegulationStatus::DIJADWALKAN()));

        // Jalankan sungguhan
        $this->artisan('permissions:evaluate-due')->assertExitCode(0);
        $this->assertTrue($dueToActivate->fresh()?->regulation_status->equals(RegulationStatus::AKTIF()));
        $this->assertTrue($futureScheduled->fresh()?->regulation_status->equals(RegulationStatus::DIJADWALKAN()));
    }

    public function test_command_deactivates_letters_for_finished_and_overdue_permissions(): void
    {
        CarbonImmutable::setTestNow('2026-12-18');

        $finishedScheduled = SantriPermission::factory()->create([
            'start_date' => '2026-12-18',
            'effective_end_date' => '2026-12-20',
            'regulation_status' => RegulationStatus::DIJADWALKAN(),
            'permission_status' => true,
            'actual_finished_date' => null,
            'is_due' => false,
        ]);

        $finishedLetter = PermissionLetter::factory()->create([
            'santri_permission_id' => $finishedScheduled->id,
            'status' => true,
        ]);

        $overduePermission = SantriPermission::factory()->create([
            'start_date' => '2026-12-10',
            'effective_end_date' => '2026-12-15',
            'regulation_status' => RegulationStatus::AKTIF(),
            'permission_status' => false,
            'actual_finished_date' => null,
            'is_due' => false,
        ]);

        $overdueLetter = PermissionLetter::factory()->create([
            'santri_permission_id' => $overduePermission->id,
            'status' => true,
        ]);

        $this->artisan('permissions:evaluate-due --dry-run')->assertExitCode(0);
        $this->assertTrue((bool) $finishedLetter->fresh()?->status);
        $this->assertTrue((bool) $overdueLetter->fresh()?->status);

        $this->artisan('permissions:evaluate-due')->assertExitCode(0);

        $this->assertTrue($finishedScheduled->fresh()?->regulation_status->equals(RegulationStatus::DIJADWALKAN()));
        $this->assertFalse((bool) $finishedScheduled->fresh()?->is_due);
        $this->assertFalse((bool) $finishedLetter->fresh()?->status);
        $this->assertFalse((bool) $overdueLetter->fresh()?->status);
        $this->assertTrue($overduePermission->fresh()?->regulation_status->equals(RegulationStatus::KADALUARSA()));
    }
}
