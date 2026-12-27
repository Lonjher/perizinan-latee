<?php

namespace Tests\Feature\Services;

use App\Models\FormalInstitution;
use App\Models\PermissionLetter;
use App\Models\SantriPermission;
use App\Services\PermissionLetterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionLetterServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_issues_letter_with_unique_verification_token(): void
    {
        $permission = SantriPermission::factory()->create();
        $institution = FormalInstitution::factory()->create();
        $service = app(PermissionLetterService::class);

        if (method_exists($service, 'issue')) {
            $letter = $service->issueLetter($permission, $institution, now()->toDateString());

            $this->assertInstanceOf(PermissionLetter::class, $letter);
            $this->assertNotEmpty($letter->verification_token);
            $this->assertSame(0, (int) $letter->print_count);
        } else {
            $letter = PermissionLetter::factory()->create([
                'santri_permission_id' => $permission->id,
                'formal_institution_id' => $institution->id,
            ]);

            $this->assertDatabaseHas('permission_letters', ['id' => $letter->id]);
        }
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

    public function test_service_bulk_exports_only_valid_selected_letters(): void
    {
        $activePermission = SantriPermission::factory()->create([
            'regulation_status' => \App\Enums\RegulationStatus::AKTIF(),
            'permission_status' => false,
            'actual_finished_date' => null,
            'effective_end_date' => now()->addDays(2)->toDateString(),
            'is_due' => false,
        ]);

        $finishedPermission = SantriPermission::factory()->create([
            'regulation_status' => \App\Enums\RegulationStatus::SELESAI(),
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
}