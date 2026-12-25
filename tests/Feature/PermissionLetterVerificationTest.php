<?php

namespace Tests\Feature;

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
        $permission = SantriPermission::factory()->create();
        $institution = FormalInstitution::factory()->create(['name' => 'MA Latee']);
        $letter = PermissionLetter::factory()->create([
            'santri_permission_id' => $permission->id,
            'formal_institution_id' => $institution->id,
            'status' => true,
        ]);

        $response = $this->get(route('permission-letters.verify', $letter->verification_token));

        $response->assertOk()
            ->assertSee('Surat Izin Valid & Aktif')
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
}
