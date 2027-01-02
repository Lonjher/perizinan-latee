<?php

namespace Tests\Feature\Services;

use App\Enums\RegulationStatus;
use App\Enums\ViolationType;
use App\Models\FormalInstitution;
use App\Models\FormalInstitutionClass;
use App\Models\PermissionExtension;
use App\Models\PermissionLetter;
use App\Models\Santri;
use App\Models\SantriPermission;
use App\Models\SantriViolation;
use App\Services\SantriPermissionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class SantriPermissionServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_non_home_permission_activates_immediately_without_kamtib_verification(): void
    {
        CarbonImmutable::setTestNow('2026-12-10');

        $santriToday = Santri::factory()->create();
        $santriFuture = Santri::factory()->create();
        $santriHome = Santri::factory()->create();
        $service = app(SantriPermissionService::class);

        $tpToday = $service->createPermission([
            'santri_id' => $santriToday->id,
            'is_sick' => true,
            'is_home' => false,
            'start_date' => '2026-12-10',
            'last_date' => '2026-12-12',
        ]);
        $this->assertTrue($tpToday->regulation_status->equals(RegulationStatus::AKTIF()));

        $tpFuture = $service->createPermission([
            'santri_id' => $santriFuture->id,
            'is_sick' => true,
            'is_home' => false,
            'start_date' => '2026-12-15',
            'last_date' => '2026-12-17',
        ]);
        $this->assertTrue($tpFuture->regulation_status->equals(RegulationStatus::DIJADWALKAN()));

        $homePermission = $service->createPermission([
            'santri_id' => $santriHome->id,
            'is_sick' => true,
            'is_home' => true,
            'start_date' => '2026-12-10',
            'last_date' => '2026-12-14',
        ]);
        $this->assertTrue($homePermission->regulation_status->equals(RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB()));

        $santriNonSickHome = Santri::factory()->create();
        $nonSickHomePermission = $service->createPermission([
            'santri_id' => $santriNonSickHome->id,
            'is_sick' => false,
            'is_home' => true,
            'start_date' => '2026-12-10',
            'last_date' => '2026-12-14',
        ]);
        $this->assertTrue($nonSickHomePermission->regulation_status->equals(RegulationStatus::AKTIF()));
    }

    public function test_create_permission_rejects_duplicate_ongoing_permission_for_same_santri(): void
    {
        CarbonImmutable::setTestNow('2026-12-10');

        $santri = Santri::factory()->create();
        $service = app(SantriPermissionService::class);

        $service->createPermission([
            'santri_id' => $santri->id,
            'is_sick' => false,
            'is_home' => false,
            'start_date' => '2026-12-10',
            'last_date' => '2026-12-12',
        ]);

        $this->expectException(InvalidArgumentException::class);

        $service->createPermission([
            'santri_id' => $santri->id,
            'is_sick' => true,
            'is_home' => false,
            'start_date' => '2026-12-11',
            'last_date' => '2026-12-13',
        ]);
    }

    public function test_extend_permission_records_late_extension_violation_when_overdue(): void
    {
        CarbonImmutable::setTestNow('2026-12-16');

        $permission = SantriPermission::factory()->create([
            'start_date' => '2026-12-10',
            'last_date' => '2026-12-14',
            'effective_end_date' => '2026-12-14',
            'regulation_status' => RegulationStatus::AKTIF(),
            'is_due' => true,
            'actual_finished_date' => null,
        ]);

        $service = app(SantriPermissionService::class);
        $extension = $service->extendPermission($permission, [
            'last_new_permission_date' => '2026-12-20',
            'submission_method' => 'offline',
            'reason' => 'Pemulihan lanjutan',
        ]);

        $this->assertInstanceOf(PermissionExtension::class, $extension);
        $this->assertSame(1, $extension->renewal_cycle);
        $this->assertSame('2026-12-20', $permission->fresh()?->effective_end_date?->toDateString());

        $this->assertDatabaseHas('santri_violations', [
            'santri_permission_id' => $permission->id,
            'permission_extension_id' => $extension->id,
            'violation_type' => ViolationType::LAMBAT_PERPANJANG()->value,
            'day_count' => 2,
        ]);
    }

    public function test_on_time_extension_updates_the_active_letter_effective_date(): void
    {
        CarbonImmutable::setTestNow('2026-12-16');

        $permission = SantriPermission::factory()->create([
            'start_date' => '2026-12-10',
            'last_date' => '2026-12-20',
            'effective_end_date' => '2026-12-20',
            'regulation_status' => RegulationStatus::AKTIF(),
            'is_due' => false,
            'actual_finished_date' => null,
        ]);
        $letter = PermissionLetter::factory()->create([
            'santri_permission_id' => $permission->id,
            'effective_date' => '2026-12-10',
            'status' => true,
        ]);

        app(SantriPermissionService::class)->extendPermission($permission, [
            'last_new_permission_date' => '2026-12-25',
            'submission_method' => 'offline',
            'reason' => 'Perpanjangan tepat waktu',
        ]);

        $this->assertTrue((bool) $letter->fresh()?->status);
        $this->assertSame('2026-12-16', $letter->fresh()?->effective_date?->toDateString());
    }

    public function test_late_extension_converts_lambat_kembali_to_lambat_perpanjang_and_reactivates_letter(): void
    {
        CarbonImmutable::setTestNow('2026-12-16');

        $institution = FormalInstitution::factory()->create();
        $institutionClass = FormalInstitutionClass::factory()->create([
            'formal_institution_id' => $institution->id,
        ]);
        $santri = Santri::factory()->create([
            'formal_institution_class_id' => $institutionClass->id,
        ]);
        $permission = SantriPermission::factory()->create([
            'santri_id' => $santri->id,
            'is_home' => true,
            'start_date' => '2026-12-10',
            'last_date' => '2026-12-14',
            'effective_end_date' => '2026-12-14',
            'regulation_status' => RegulationStatus::AKTIF(),
            'is_due' => true,
            'permission_status' => false,
            'actual_finished_date' => null,
        ]);

        SantriViolation::factory()->create([
            'santri_permission_id' => $permission->id,
            'santri_id' => $permission->santri_id,
            'permission_extension_id' => null,
            'violation_type' => ViolationType::LAMBAT_KEMBALI(),
            'day_count' => 2,
            'is_verified' => false,
        ]);

        $letter = PermissionLetter::factory()->create([
            'santri_permission_id' => $permission->id,
            'formal_institution_id' => $institution->id,
            'effective_date' => '2026-12-14',
            'status' => false,
        ]);

        $extension = app(SantriPermissionService::class)->extendPermission($permission, [
            'last_new_permission_date' => '2026-12-20',
            'submission_method' => 'offline',
            'reason' => 'Perpanjangan setelah jatuh tempo',
        ]);

        // Tidak boleh ada duplikat pelanggaran: berubah menjadi lambat_perpanjang
        $this->assertDatabaseCount('santri_violations', 1);
        $this->assertDatabaseHas('santri_violations', [
            'santri_permission_id' => $permission->id,
            'permission_extension_id' => $extension->id,
            'violation_type' => ViolationType::LAMBAT_PERPANJANG()->value,
            'day_count' => 2,
        ]);
        $this->assertDatabaseMissing('santri_violations', [
            'santri_permission_id' => $permission->id,
            'violation_type' => ViolationType::LAMBAT_KEMBALI()->value,
        ]);

        // Surat izin aktif kembali sesuai tanggal pengajuan perpanjangan
        $freshLetter = $letter->fresh();
        $this->assertTrue((bool) $freshLetter?->status);
        $this->assertSame('2026-12-16', $freshLetter?->effective_date?->toDateString());
        $this->assertTrue((bool) $freshLetter?->isCurrentlyValid());
        $this->assertTrue($permission->fresh()?->regulation_status->equals(RegulationStatus::AKTIF()));
    }

    public function test_extension_with_past_deadline_keeps_permission_expired_and_deactivates_letters(): void
    {
        CarbonImmutable::setTestNow('2026-12-16');

        $permission = SantriPermission::factory()->create([
            'start_date' => '2026-12-10',
            'last_date' => '2026-12-14',
            'effective_end_date' => '2026-12-14',
            'regulation_status' => RegulationStatus::KADALUARSA(),
            'is_due' => true,
            'permission_status' => false,
            'actual_finished_date' => null,
        ]);
        $letter = PermissionLetter::factory()->create([
            'santri_permission_id' => $permission->id,
            'status' => true,
        ]);

        $extension = app(SantriPermissionService::class)->extendPermission($permission, [
            'last_new_permission_date' => '2026-12-15',
            'submission_method' => 'offline',
            'reason' => 'Batas perpanjangan masih terlewat',
        ]);

        $this->assertTrue($extension->fresh()?->is_due);
        $this->assertTrue($permission->fresh()?->regulation_status->equals(RegulationStatus::KADALUARSA()));
        $this->assertTrue($permission->fresh()?->is_due);
        $this->assertFalse((bool) $letter->fresh()?->status);
    }

    public function test_expired_permission_can_be_extended_and_reactivated(): void
    {
        CarbonImmutable::setTestNow('2026-12-16');

        $permission = SantriPermission::factory()->create([
            'start_date' => '2026-12-10',
            'last_date' => '2026-12-14',
            'effective_end_date' => '2026-12-14',
            'regulation_status' => RegulationStatus::KADALUARSA(),
            'is_due' => true,
            'permission_status' => false,
            'actual_finished_date' => null,
        ]);

        app(SantriPermissionService::class)->extendPermission($permission, [
            'last_new_permission_date' => '2026-12-20',
            'submission_method' => 'offline',
            'reason' => 'Perpanjangan izin',
        ]);

        $this->assertTrue($permission->fresh()?->regulation_status->equals(RegulationStatus::AKTIF()));
        $this->assertFalse((bool) $permission->fresh()?->is_due);
        $this->assertDatabaseHas('santri_violations', [
            'santri_permission_id' => $permission->id,
            'violation_type' => ViolationType::LAMBAT_PERPANJANG()->value,
        ]);
    }

    public function test_finish_permission_marks_completed_deactivates_letters_and_syncs_late_violation(): void
    {
        $permission = SantriPermission::factory()->create([
            'is_home' => true,
            'start_date' => '2026-12-10',
            'last_date' => '2026-12-14',
            'effective_end_date' => '2026-12-14',
            'regulation_status' => RegulationStatus::KADALUARSA(),
            'is_due' => true,
            'permission_status' => false,
            'actual_finished_date' => null,
        ]);

        $letter = PermissionLetter::factory()->create([
            'santri_permission_id' => $permission->id,
            'status' => true,
        ]);

        $service = app(SantriPermissionService::class);
        $finished = $service->finishPermission(
            permission: $permission,
            actualFinishedDate: '2026-12-17',
            regulationStatus: RegulationStatus::SELESAI(),
            isExemption: true,
            exemptionExcuse: 'Kendala transportasi'
        );

        $this->assertTrue($finished->permission_status);
        $this->assertTrue($finished->regulation_status->equals(RegulationStatus::SELESAI()));
        $this->assertSame('2026-12-17', $finished->actual_finished_date?->toDateString());

        $freshLetter = $letter->fresh();
        $this->assertFalse((bool) $freshLetter?->status);
        $this->assertFalse((bool) $freshLetter?->isCurrentlyValid());

        $violation = SantriViolation::query()
            ->where('santri_permission_id', $permission->id)
            ->where('violation_type', ViolationType::LAMBAT_KEMBALI()->value)
            ->first();

        $this->assertNotNull($violation);
        $this->assertSame(3, $violation->day_count);
        $this->assertTrue((bool) $violation->is_exemption);
        $this->assertSame('Kendala transportasi', $violation->exemption_excuse);
    }

    public function test_finish_non_home_permission_records_lambat_verifikasi(): void
    {
        $permission = SantriPermission::factory()->create([
            'is_home' => false,
            'start_date' => '2026-12-10',
            'last_date' => '2026-12-12',
            'effective_end_date' => '2026-12-12',
            'regulation_status' => RegulationStatus::AKTIF(),
            'permission_status' => false,
            'actual_finished_date' => null,
        ]);

        app(SantriPermissionService::class)->finishPermission(
            permission: $permission,
            actualFinishedDate: '2026-12-14',
        );

        $this->assertDatabaseHas('santri_violations', [
            'santri_permission_id' => $permission->id,
            'violation_type' => ViolationType::LAMBAT_VERIFIKASI()->value,
            'day_count' => 2,
        ]);
    }
}
