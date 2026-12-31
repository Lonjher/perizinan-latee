<?php

namespace Tests\Feature;

use App\Enums\RegulationStatus;
use App\Models\FormalInstitution;
use App\Models\PermissionLetter;
use App\Models\SantriPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionLetterVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_active_letter_token_displays_verification_details(): void
    {
        $permission = SantriPermission::factory()->create([
            'regulation_status' => RegulationStatus::AKTIF(),
            'permission_status' => false,
            'actual_finished_date' => null,
            'is_due' => false,
            'start_date' => now()->toDateString(),
            'effective_end_date' => now()->addDays(2)->toDateString(),
        ]);
        $institution = FormalInstitution::factory()->create(['name' => 'MA Latee']);
        $letter = PermissionLetter::factory()->create([
            'santri_permission_id' => $permission->id,
            'formal_institution_id' => $institution->id,
            'status' => true,
        ]);

        $response = $this->get(route('permission-letters.verify', $letter->verification_token));

        $response->assertOk()
            ->assertSee('Surat Izin Valid &amp; Aktif', false)
            ->assertDontSee('sudah tidak aktif', false)
            ->assertSee($permission->santri->name)
            ->assertSee('MA Latee');
    }

    public function test_inactive_letter_token_displays_inactive_status(): void
    {
        $letter = PermissionLetter::factory()->create([
            'status' => false,
        ]);

        $response = $this->get(route('permission-letters.verify', $letter->verification_token));

        $response->assertOk()
            ->assertSee('Surat Izin Tidak Aktif');
    }

    public function test_unknown_letter_token_returns_not_found(): void
    {
        $response = $this->get(route('permission-letters.verify', str_repeat('x', 64)));

        $response->assertNotFound()
            ->assertSee('Surat Tidak Ditemukan');
    }

    public function test_replaced_letter_displays_superseded_message(): void
    {
        $permission = SantriPermission::factory()->create([
            'regulation_status' => RegulationStatus::AKTIF(),
            'permission_status' => false,
            'actual_finished_date' => null,
            'is_due' => false,
            'effective_end_date' => now()->addDays(2)->toDateString(),
        ]);

        $olderLetter = PermissionLetter::factory()->create([
            'santri_permission_id' => $permission->id,
            'status' => false,
        ]);
        PermissionLetter::factory()->create([
            'santri_permission_id' => $permission->id,
            'status' => true,
        ]);

        $response = $this->get(route('permission-letters.verify', $olderLetter->verification_token));

        $response->assertOk()
            ->assertSee('Surat Izin Tidak Aktif')
            ->assertSee('digantikan oleh surat izin yang lebih baru', false);
    }

    public function test_letter_for_finished_permission_displays_finished_message(): void
    {
        $permission = SantriPermission::factory()->create([
            'regulation_status' => RegulationStatus::AKTIF(),
            'permission_status' => true,
            'actual_finished_date' => now()->toDateString(),
        ]);
        $letter = PermissionLetter::factory()->create([
            'santri_permission_id' => $permission->id,
            'status' => true,
        ]);

        $response = $this->get(route('permission-letters.verify', $letter->verification_token));

        $response->assertOk()
            ->assertSee('Surat Izin Tidak Aktif')
            ->assertSee('Selesai')
            ->assertSee('Masa perizinan terkait surat ini telah', false);
    }
}
