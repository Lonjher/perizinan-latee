<?php

namespace Tests\Feature\Services;

use App\Enums\RegulationStatus;
use App\Models\FormalInstitution;
use App\Models\FormalInstitutionClass;
use App\Models\PermissionLetter;
use App\Models\Santri;
use App\Models\SantriPermission;
use App\Services\PermissionLetterService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PermissionLetterServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_service_issues_letter_with_unique_verification_token(): void
    {
        $permission = SantriPermission::factory()->create([
            'regulation_status' => RegulationStatus::AKTIF(),
            'permission_status' => false,
            'actual_finished_date' => null,
            'is_due' => false,
            'start_date' => now()->toDateString(),
            'effective_end_date' => now()->addDays(2)->toDateString(),
        ]);
        $institution = FormalInstitution::factory()->create();
        $service = app(PermissionLetterService::class);

        $letter = $service->issueLetter($permission, $institution, now()->toDateString());

        $this->assertInstanceOf(PermissionLetter::class, $letter);
        $this->assertNotEmpty($letter->verification_token);
        $this->assertSame(64, strlen($letter->verification_token));
        $this->assertTrue((bool) $letter->status);
        $this->assertSame(0, (int) $letter->print_count);
        $this->assertSame(
            route('permission-letters.verify', ['token' => $letter->verification_token]),
            $service->verificationUrl($letter)
        );
    }

    public function test_service_increments_print_count_when_printed(): void
    {
        $letter = PermissionLetter::factory()->create([
            'print_count' => 0,
        ]);

        $service = app(PermissionLetterService::class);
        $updated = $service->recordPrint($letter);

        $this->assertSame(1, (int) $updated->print_count);
    }

    public function test_service_increments_print_count_when_exported_to_excel(): void
    {
        $institution = FormalInstitution::factory()->create();
        $permission = SantriPermission::factory()->create();
        $effectiveDate = now()->toDateString();

        $letter = PermissionLetter::factory()->create([
            'santri_permission_id' => $permission->id,
            'formal_institution_id' => $institution->id,
            'effective_date' => $effectiveDate,
            'status' => true,
            'print_count' => 0,
            'last_printed_at' => null,
        ]);

        $response = app(PermissionLetterService::class)->exportExcel($institution->id, $effectiveDate);

        $this->assertNotNull($response);

        $fresh = $letter->fresh();
        $this->assertSame(1, (int) $fresh?->print_count);
        $this->assertNotNull($fresh?->last_printed_at);
    }

    public function test_daily_generation_keeps_one_letter_active_through_the_permission_period(): void
    {
        CarbonImmutable::setTestNow('2026-12-10');

        $institution = FormalInstitution::factory()->create();
        $class = FormalInstitutionClass::factory()->create([
            'formal_institution_id' => $institution->id,
        ]);
        $santri = Santri::factory()->create([
            'formal_institution_class_id' => $class->id,
        ]);
        $permission = SantriPermission::factory()->create([
            'santri_id' => $santri->id,
            'start_date' => '2026-12-10',
            'last_date' => '2026-12-15',
            'effective_end_date' => '2026-12-15',
            'regulation_status' => RegulationStatus::AKTIF(),
            'permission_status' => false,
            'actual_finished_date' => null,
            'is_due' => false,
        ]);
        $service = app(PermissionLetterService::class);

        $firstRun = $service->issueActiveLetters('2026-12-10');
        $letter = PermissionLetter::query()->firstOrFail();
        $nextDayRun = $service->issueActiveLetters('2026-12-11');

        $this->assertSame(1, $firstRun['created']);
        $this->assertSame(0, $nextDayRun['created']);
        $this->assertSame(1, $nextDayRun['skipped']);
        $this->assertDatabaseCount('permission_letters', 1);
        $this->assertTrue((bool) $letter->fresh()?->status);
        $this->assertSame('2026-12-10', $letter->fresh()?->effective_date?->toDateString());
    }

    public function test_export_includes_an_active_letter_for_any_date_in_its_permission_period(): void
    {
        CarbonImmutable::setTestNow('2026-12-11');

        $institution = FormalInstitution::factory()->create();
        $permission = SantriPermission::factory()->create([
            'start_date' => '2026-12-10',
            'last_date' => '2026-12-15',
            'effective_end_date' => '2026-12-15',
            'regulation_status' => RegulationStatus::AKTIF(),
            'permission_status' => false,
            'actual_finished_date' => null,
            'is_due' => false,
        ]);
        $letter = PermissionLetter::factory()->create([
            'santri_permission_id' => $permission->id,
            'formal_institution_id' => $institution->id,
            'effective_date' => '2026-12-10',
            'status' => true,
        ]);

        $response = app(PermissionLetterService::class)->exportExcel($institution->id, '2026-12-11');

        $this->assertNotNull($response);
        $this->assertSame(1, (int) $letter->fresh()?->print_count);
    }

    public function test_service_bulk_exports_only_valid_selected_letters(): void
    {
        $activePermission = SantriPermission::factory()->create([
            'regulation_status' => RegulationStatus::AKTIF(),
            'permission_status' => false,
            'actual_finished_date' => null,
            'effective_end_date' => now()->addDays(2)->toDateString(),
            'is_due' => false,
        ]);

        $finishedPermission = SantriPermission::factory()->create([
            'regulation_status' => RegulationStatus::SELESAI(),
            'permission_status' => true,
            'actual_finished_date' => now()->toDateString(),
        ]);

        $validLetter = PermissionLetter::factory()->create([
            'santri_permission_id' => $activePermission->id,
            'status' => true,
            'print_count' => 0,
        ]);

        $invalidLetter = PermissionLetter::factory()->create([
            'santri_permission_id' => $finishedPermission->id,
            'status' => true,
            'print_count' => 0,
        ]);

        $response = app(PermissionLetterService::class)->exportSelectedExcel([
            $validLetter->id,
            $invalidLetter->id,
        ]);

        $this->assertNotNull($response);
        $this->assertSame(1, (int) $validLetter->fresh()?->print_count);
        $this->assertSame(0, (int) $invalidLetter->fresh()?->print_count);
    }

    public function test_issuing_new_active_letter_deactivates_previous_active_letters(): void
    {
        $institution = FormalInstitution::factory()->create();
        $permission = SantriPermission::factory()->create([
            'regulation_status' => RegulationStatus::AKTIF(),
            'permission_status' => false,
            'actual_finished_date' => null,
            'is_due' => false,
            'start_date' => now()->toDateString(),
            'effective_end_date' => now()->addDays(5)->toDateString(),
        ]);

        $service = app(PermissionLetterService::class);
        $dayOne = $service->issueLetter($permission, $institution, now()->toDateString());
        $dayTwo = $service->issueLetter($permission, $institution, now()->addDay()->toDateString());

        $this->assertFalse((bool) $dayOne->fresh()?->status);
        $this->assertTrue((bool) $dayTwo->fresh()?->status);
    }

    public function test_issue_letter_rejects_finished_and_pending_verification_permissions(): void
    {
        $institution = FormalInstitution::factory()->create();
        $service = app(PermissionLetterService::class);

        $finished = SantriPermission::factory()->create([
            'regulation_status' => RegulationStatus::SELESAI(),
            'permission_status' => true,
            'actual_finished_date' => now()->toDateString(),
        ]);

        try {
            $service->issueLetter($finished, $institution, now()->toDateString());
            $this->fail('Seharusnya menolak perizinan selesai.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('santri_permission_id', $e->errors());
        }

        $pending = SantriPermission::factory()->create([
            'regulation_status' => RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB(),
            'permission_status' => false,
            'actual_finished_date' => null,
            'is_due' => false,
        ]);

        try {
            $service->issueLetter($pending, $institution, now()->toDateString());
            $this->fail('Seharusnya menolak perizinan menunggu verifikasi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('santri_permission_id', $e->errors());
        }
    }
}
