<?php

namespace Tests\Feature\Policies;

use App\Enums\RegulationStatus;
use App\Enums\ViolationType;
use App\Models\FormalInstitution;
use App\Models\PermissionExtension;
use App\Models\PermissionLetter;
use App\Models\Santri;
use App\Models\SantriPermission;
use App\Models\SantriViolation;
use App\Models\User;
use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class PermissionPoliciesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionRoleSeeder::class);
    }

    private function makeUserWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function makePermission(bool $isSick, bool $finished = false): SantriPermission
    {
        $santri = Santri::factory()->create();

        return SantriPermission::factory()->create([
            'santri_id' => $santri->id,
            'is_sick' => $isSick,
            'regulation_status' => RegulationStatus::AKTIF(),
            'actual_finished_date' => $finished ? now()->toDateString() : null,
        ]);
    }

    public function test_santri_permission_policy_for_dok_kamtib_and_bk(): void
    {
        $dok = $this->makeUserWithRole('dok');
        $kamtib = $this->makeUserWithRole('kamtib');
        $bk = $this->makeUserWithRole('bk');

        $sickPermission = $this->makePermission(isSick: true, finished: false);
        $nonSickPermission = $this->makePermission(isSick: false, finished: false);
        $finishedSickPermission = $this->makePermission(isSick: true, finished: true);

        // viewAny & create
        $this->assertTrue(Gate::forUser($dok)->allows('viewAny', SantriPermission::class));
        $this->assertTrue(Gate::forUser($kamtib)->allows('viewAny', SantriPermission::class));
        $this->assertTrue(Gate::forUser($bk)->allows('viewAny', SantriPermission::class));

        $this->assertTrue(Gate::forUser($dok)->allows('create', SantriPermission::class));
        $this->assertTrue(Gate::forUser($kamtib)->allows('create', SantriPermission::class));
        $this->assertTrue(Gate::forUser($bk)->allows('create', SantriPermission::class));

        // update: DOK hanya izin sakit yang belum selesai; KAMTIB semua; BK tidak boleh
        $this->assertTrue(Gate::forUser($dok)->allows('update', $sickPermission));
        $this->assertFalse(Gate::forUser($dok)->allows('update', $nonSickPermission));
        $this->assertFalse(Gate::forUser($dok)->allows('update', $finishedSickPermission));
        $this->assertTrue(Gate::forUser($kamtib)->allows('update', $nonSickPermission));
        $this->assertFalse(Gate::forUser($bk)->allows('update', $sickPermission));
        $this->assertFalse(Gate::forUser($bk)->allows('update', $nonSickPermission));

        // verify & delete: hanya KAMTIB
        $this->assertFalse(Gate::forUser($dok)->allows('verify', $sickPermission));
        $this->assertFalse(Gate::forUser($bk)->allows('verify', $sickPermission));
        $this->assertTrue(Gate::forUser($kamtib)->allows('verify', $sickPermission));

        $this->assertFalse(Gate::forUser($dok)->allows('delete', $sickPermission));
        $this->assertFalse(Gate::forUser($bk)->allows('delete', $sickPermission));
        $this->assertTrue(Gate::forUser($kamtib)->allows('delete', $sickPermission));

        // finish: DOK hanya izin sakit aktif; KAMTIB izin aktif; BK tidak boleh
        $this->assertTrue(Gate::forUser($dok)->allows('finish', $sickPermission));
        $this->assertFalse(Gate::forUser($dok)->allows('finish', $nonSickPermission));
        $this->assertFalse(Gate::forUser($dok)->allows('finish', $finishedSickPermission));
        $this->assertTrue(Gate::forUser($kamtib)->allows('finish', $nonSickPermission));
        $this->assertFalse(Gate::forUser($kamtib)->allows('finish', $finishedSickPermission));
        $this->assertFalse(Gate::forUser($bk)->allows('finish', $sickPermission));
    }

    public function test_permission_extension_policy_for_dok_kamtib_and_bk(): void
    {
        $dok = $this->makeUserWithRole('dok');
        $kamtib = $this->makeUserWithRole('kamtib');
        $bk = $this->makeUserWithRole('bk');

        $sickPermission = $this->makePermission(isSick: true, finished: false);
        $nonSickPermission = $this->makePermission(isSick: false, finished: false);
        $finishedPermission = $this->makePermission(isSick: true, finished: true);

        $extension = PermissionExtension::factory()->create([
            'santri_permission_id' => $sickPermission->id,
        ]);

        // viewAny & view
        $this->assertTrue(Gate::forUser($dok)->allows('viewAny', PermissionExtension::class));
        $this->assertTrue(Gate::forUser($kamtib)->allows('view', $extension));
        $this->assertTrue(Gate::forUser($bk)->allows('view', $extension));

        // create dengan konteks permission
        $this->assertTrue(Gate::forUser($dok)->allows('create', [PermissionExtension::class, $sickPermission]));
        $this->assertFalse(Gate::forUser($dok)->allows('create', [PermissionExtension::class, $nonSickPermission]));
        $this->assertFalse(Gate::forUser($dok)->allows('create', [PermissionExtension::class, $finishedPermission]));

        $this->assertTrue(Gate::forUser($bk)->allows('create', [PermissionExtension::class, $nonSickPermission]));
        $this->assertFalse(Gate::forUser($bk)->allows('create', [PermissionExtension::class, $finishedPermission]));

        $this->assertTrue(Gate::forUser($kamtib)->allows('create', [PermissionExtension::class, $nonSickPermission]));
        $this->assertFalse(Gate::forUser($kamtib)->allows('create', [PermissionExtension::class, $finishedPermission]));

        // delete: hanya KAMTIB
        $this->assertFalse(Gate::forUser($dok)->allows('delete', $extension));
        $this->assertFalse(Gate::forUser($bk)->allows('delete', $extension));
        $this->assertTrue(Gate::forUser($kamtib)->allows('delete', $extension));
    }

    public function test_santri_violation_policy_for_dok_kamtib_and_bk(): void
    {
        $dok = $this->makeUserWithRole('dok');
        $kamtib = $this->makeUserWithRole('kamtib');
        $bk = $this->makeUserWithRole('bk');

        $permission = $this->makePermission(isSick: false, finished: false);
        $violation = SantriViolation::factory()->create([
            'santri_permission_id' => $permission->id,
            'santri_id' => $permission->santri_id,
            'violation_type' => ViolationType::LAMBAT_KEMBALI(),
            'is_verified' => false,
        ]);

        // DOK tidak punya akses pelanggaran
        $this->assertFalse(Gate::forUser($dok)->allows('viewAny', SantriViolation::class));
        $this->assertFalse(Gate::forUser($dok)->allows('view', $violation));
        $this->assertFalse(Gate::forUser($dok)->allows('create', SantriViolation::class));
        $this->assertFalse(Gate::forUser($dok)->allows('update', $violation));
        $this->assertFalse(Gate::forUser($dok)->allows('verify', $violation));
        $this->assertFalse(Gate::forUser($dok)->allows('delete', $violation));

        // BK bisa lihat, buat, dan update, tetapi tidak bisa verify/delete
        $this->assertTrue(Gate::forUser($bk)->allows('viewAny', SantriViolation::class));
        $this->assertTrue(Gate::forUser($bk)->allows('view', $violation));
        $this->assertTrue(Gate::forUser($bk)->allows('create', SantriViolation::class));
        $this->assertTrue(Gate::forUser($bk)->allows('update', $violation));
        $this->assertFalse(Gate::forUser($bk)->allows('verify', $violation));
        $this->assertFalse(Gate::forUser($bk)->allows('delete', $violation));

        // KAMTIB penuh
        $this->assertTrue(Gate::forUser($kamtib)->allows('viewAny', SantriViolation::class));
        $this->assertTrue(Gate::forUser($kamtib)->allows('verify', $violation));
        $this->assertTrue(Gate::forUser($kamtib)->allows('delete', $violation));
    }

    public function test_permission_letter_policy_for_dok_kamtib_and_bk(): void
    {
        $dok = $this->makeUserWithRole('dok');
        $kamtib = $this->makeUserWithRole('kamtib');
        $bk = $this->makeUserWithRole('bk');

        $sickPermission = $this->makePermission(isSick: true, finished: false);
        $nonSickPermission = $this->makePermission(isSick: false, finished: false);
        $institution = FormalInstitution::factory()->create();

        $sickLetter = PermissionLetter::factory()->create([
            'santri_permission_id' => $sickPermission->id,
            'formal_institution_id' => $institution->id,
        ]);

        $nonSickLetter = PermissionLetter::factory()->create([
            'santri_permission_id' => $nonSickPermission->id,
            'formal_institution_id' => $institution->id,
        ]);

        // viewAny
        $this->assertTrue(Gate::forUser($dok)->allows('viewAny', PermissionLetter::class));
        $this->assertTrue(Gate::forUser($kamtib)->allows('viewAny', PermissionLetter::class));
        $this->assertTrue(Gate::forUser($bk)->allows('viewAny', PermissionLetter::class));

        // create: DOK hanya surat sakit; KAMTIB semua; BK tidak boleh
        $this->assertTrue(Gate::forUser($dok)->allows('create', [PermissionLetter::class, $sickPermission]));
        $this->assertFalse(Gate::forUser($dok)->allows('create', [PermissionLetter::class, $nonSickPermission]));
        $this->assertTrue(Gate::forUser($kamtib)->allows('create', [PermissionLetter::class, $nonSickPermission]));
        $this->assertFalse(Gate::forUser($bk)->allows('create', [PermissionLetter::class, $sickPermission]));

        // print: DOK hanya surat sakit; KAMTIB semua; BK tidak boleh
        $this->assertTrue(Gate::forUser($dok)->allows('print', $sickLetter));
        $this->assertFalse(Gate::forUser($dok)->allows('print', $nonSickLetter));
        $this->assertTrue(Gate::forUser($kamtib)->allows('print', $nonSickLetter));
        $this->assertFalse(Gate::forUser($bk)->allows('print', $sickLetter));

        // delete: hanya KAMTIB
        $this->assertFalse(Gate::forUser($dok)->allows('delete', $sickLetter));
        $this->assertFalse(Gate::forUser($bk)->allows('delete', $sickLetter));
        $this->assertTrue(Gate::forUser($kamtib)->allows('delete', $sickLetter));
    }
}