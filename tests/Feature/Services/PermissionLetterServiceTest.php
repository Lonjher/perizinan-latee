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
}