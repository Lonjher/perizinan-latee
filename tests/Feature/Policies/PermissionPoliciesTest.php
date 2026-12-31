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
            'regulation_status' => $finished ? RegulationStatus::SELESAI() : RegulationStatus::AKTIF(),
            'permission_status' => $finished,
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

        // viewAny
        $this->assertTrue(Gate::forUser($dok)->allows('viewAny', SantriPermission::class));
        $this->assertTrue(Gate::forUser($kamtib)->allows('viewAny', SantriPermission::class));
        $this->assertTrue(Gate::forUser($bk)->allows('viewAny', SantriPermission::class));

        // create: DOK hanya sakit; KAMTIB hanya non-sakit; BK tidak boleh
        $this->assertTrue(Gate::forUser($dok)->allows('create', [SantriPermission::class, true]));
        $this->assertFalse(Gate::forUser($dok)->allows('create', [SantriPermission::class, false]));

        $this->assertFalse(Gate::forUser($kamtib)->allows('create', [SantriPermission::class, true]));
        $this->assertTrue(Gate::forUser($kamtib)->allows('create', [SantriPermission::class, false]));

        $this->assertFalse(Gate::forUser($bk)->allows('create', [SantriPermission::class, true]));
        $this->assertFalse(Gate::forUser($bk)->allows('create', [SantriPermission::class, false]));

        // update: DOK hanya izin sakit yang belum selesai; KAMTIB hanya non-sakit; BK tidak boleh
        $this->assertTrue(Gate::forUser($dok)->allows('update', $sickPermission));
        $this->assertFalse(Gate::forUser($dok)->allows('update', $nonSickPermission));
        $this->assertFalse(Gate::forUser($dok)->allows('update', $finishedSickPermission));
        $this->assertFalse(Gate::forUser($kamtib)->allows('update', $sickPermission));
        $this->assertTrue(Gate::forUser($kamtib)->allows('update', $nonSickPermission));
        $this->assertFalse(Gate::forUser($bk)->allows('update', $sickPermission));
        $this->assertFalse(Gate::forUser($bk)->allows('update', $nonSickPermission));

        // Verification is only available while permission awaits KAMTIB.
        $this->assertFalse(Gate::forUser($dok)->allows('verify', $sickPermission));
        $this->assertFalse(Gate::forUser($bk)->allows('verify', $sickPermission));
        $this->assertFalse(Gate::forUser($kamtib)->allows('verify', $sickPermission));

        // delete: DOK hanya izin sakit belum selesai; KAMTIB hanya non-sakit belum selesai; BK tidak boleh
        $finishedNonSickPermission = $this->makePermission(isSick: false, finished: true);
        $this->assertTrue(Gate::forUser($dok)->allows('delete', $sickPermission));
        $this->assertFalse(Gate::forUser($dok)->allows('delete', $nonSickPermission));
        $this->assertFalse(Gate::forUser($dok)->allows('delete', $finishedSickPermission));
        $this->assertFalse(Gate::forUser($kamtib)->allows('delete', $sickPermission));
        $this->assertTrue(Gate::forUser($kamtib)->allows('delete', $nonSickPermission));
        $this->assertFalse(Gate::forUser($kamtib)->allows('delete', $finishedNonSickPermission));
        $this->assertFalse(Gate::forUser($bk)->allows('delete', $sickPermission));

        // finish: AKTIF atau KADALUARSA; KAMTIB semua aktif; DOK & BK hanya sakit & tidak pulang
        $sickNonHomePermission = SantriPermission::factory()->create([
            'is_sick' => true,
            'is_home' => false,
            'regulation_status' => RegulationStatus::AKTIF(),
            'actual_finished_date' => null,
        ]);
        $sickHomePermission = SantriPermission::factory()->create([
            'is_sick' => true,
            'is_home' => true,
            'regulation_status' => RegulationStatus::AKTIF(),
            'actual_finished_date' => null,
        ]);
        $pendingSickPermission = SantriPermission::factory()->create([
            'is_sick' => true,
            'is_home' => true,
            'regulation_status' => RegulationStatus::MENUNGGU_VERIFIKASI_KAMTIB(),
            'actual_finished_date' => null,
        ]);
        $this->assertFalse(Gate::forUser($dok)->allows('verify', $pendingSickPermission));
        $this->assertFalse(Gate::forUser($bk)->allows('verify', $pendingSickPermission));
        $this->assertTrue(Gate::forUser($kamtib)->allows('verify', $pendingSickPermission));
        $this->assertTrue(Gate::forUser($dok)->allows('finish', $sickNonHomePermission));
        $this->assertFalse(Gate::forUser($dok)->allows('finish', $sickHomePermission));
        $this->assertFalse(Gate::forUser($dok)->allows('finish', $nonSickPermission));
        $this->assertFalse(Gate::forUser($dok)->allows('finish', $pendingSickPermission));
        $this->assertFalse(Gate::forUser($dok)->allows('finish', $finishedSickPermission));

        $this->assertTrue(Gate::forUser($kamtib)->allows('finish', $sickHomePermission));
        $this->assertTrue(Gate::forUser($kamtib)->allows('finish', $nonSickPermission));
        $this->assertFalse(Gate::forUser($kamtib)->allows('finish', $sickNonHomePermission));
        $this->assertFalse(Gate::forUser($kamtib)->allows('finish', $pendingSickPermission));
        $this->assertFalse(Gate::forUser($kamtib)->allows('finish', $finishedSickPermission));

        $this->assertFalse(Gate::forUser($bk)->allows('finish', $sickNonHomePermission));
        $this->assertFalse(Gate::forUser($bk)->allows('finish', $sickHomePermission));
        $this->assertFalse(Gate::forUser($bk)->allows('finish', $nonSickPermission));

        $admin = $this->makeUserWithRole('admin');
        $this->assertTrue(Gate::forUser($admin)->allows('create', [SantriPermission::class, true]));
        $this->assertTrue(Gate::forUser($admin)->allows('update', $sickPermission));
        $this->assertTrue(Gate::forUser($admin)->allows('finish', $sickHomePermission));
        $this->assertFalse(Gate::forUser($admin)->allows('finish', $pendingSickPermission));
        $this->assertFalse(Gate::forUser($admin)->allows('finish', $finishedSickPermission));

        $expiredPermission = SantriPermission::factory()->create([
            'is_sick' => false,
            'is_home' => true,
            'regulation_status' => RegulationStatus::KADALUARSA(),
            'is_due' => true,
            'permission_status' => false,
            'actual_finished_date' => null,
        ]);
        $this->assertTrue(Gate::forUser($kamtib)->allows('finish', $expiredPermission));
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

        // viewAny & view: semua boleh lihat
        $this->assertTrue(Gate::forUser($dok)->allows('viewAny', PermissionExtension::class));
        $this->assertTrue(Gate::forUser($kamtib)->allows('view', $extension));
        $this->assertTrue(Gate::forUser($bk)->allows('view', $extension));

        // create/update/delete: hanya KAMTIB (dan tidak boleh untuk izin sakit tidak pulang)
        $sickNonHomePermission = SantriPermission::factory()->create([
            'is_sick' => true,
            'is_home' => false,
            'regulation_status' => RegulationStatus::AKTIF(),
            'actual_finished_date' => null,
        ]);
        $this->assertFalse(Gate::forUser($dok)->allows('create', [PermissionExtension::class, $sickPermission]));
        $this->assertFalse(Gate::forUser($bk)->allows('create', [PermissionExtension::class, $nonSickPermission]));
        $this->assertTrue(Gate::forUser($kamtib)->allows('create', [PermissionExtension::class, $nonSickPermission]));
        $this->assertFalse(Gate::forUser($kamtib)->allows('create', [PermissionExtension::class, $sickNonHomePermission]));
        $this->assertFalse(Gate::forUser($kamtib)->allows('create', [PermissionExtension::class, $finishedPermission]));

        $expiredPermission = SantriPermission::factory()->create([
            'is_sick' => false,
            'regulation_status' => RegulationStatus::KADALUARSA(),
            'is_due' => true,
            'permission_status' => false,
            'actual_finished_date' => null,
        ]);
        $this->assertTrue(Gate::forUser($kamtib)->allows('create', [PermissionExtension::class, $expiredPermission]));

        $this->assertFalse(Gate::forUser($dok)->allows('update', $extension));
        $this->assertFalse(Gate::forUser($bk)->allows('update', $extension));
        $this->assertTrue(Gate::forUser($kamtib)->allows('update', $extension));

        $this->assertFalse(Gate::forUser($dok)->allows('delete', $extension));
        $this->assertFalse(Gate::forUser($bk)->allows('delete', $extension));
        $this->assertTrue(Gate::forUser($kamtib)->allows('delete', $extension));

        $admin = $this->makeUserWithRole('admin');
        $this->assertTrue(Gate::forUser($admin)->allows('create', [PermissionExtension::class, $nonSickPermission]));
        $this->assertTrue(Gate::forUser($admin)->allows('update', $extension));
        $this->assertTrue(Gate::forUser($admin)->allows('delete', $extension));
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

        // DOK dan BK hanya boleh view; KAMTIB dapat verifikasi selesai maupun dispensasi.
        foreach ([$dok, $bk] as $user) {
            $this->assertTrue(Gate::forUser($user)->allows('viewAny', SantriViolation::class));
            $this->assertTrue(Gate::forUser($user)->allows('view', $violation));
            $this->assertFalse(Gate::forUser($user)->allows('create', SantriViolation::class));
            $this->assertFalse(Gate::forUser($user)->allows('update', $violation));
            $this->assertFalse(Gate::forUser($user)->allows('verify', $violation));
            $this->assertFalse(Gate::forUser($user)->allows('delete', $violation));
        }
        $this->assertTrue(Gate::forUser($kamtib)->allows('verify', $violation));

        // Admin melewati pembatasan role, tetapi verifikasi tetap hanya untuk pelanggaran pending.
        $admin = $this->makeUserWithRole('admin');
        $this->assertTrue(Gate::forUser($admin)->allows('verify', $violation));
        $this->assertTrue(Gate::forUser($admin)->allows('delete', $violation));

        $violation->update(['is_verified' => true]);
        $this->assertFalse(Gate::forUser($admin)->allows('verify', $violation));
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
            'status' => true,
        ]);

        // viewAny: semua boleh lihat
        $this->assertTrue(Gate::forUser($dok)->allows('viewAny', PermissionLetter::class));
        $this->assertTrue(Gate::forUser($kamtib)->allows('viewAny', PermissionLetter::class));
        $this->assertTrue(Gate::forUser($bk)->allows('viewAny', PermissionLetter::class));

        // BK hanya membuat, mencetak, dan mencabut; update/delete hanya Admin.
        $this->assertFalse(Gate::forUser($dok)->allows('create', [PermissionLetter::class, $sickPermission]));
        $this->assertFalse(Gate::forUser($kamtib)->allows('create', [PermissionLetter::class, $nonSickPermission]));
        $this->assertTrue(Gate::forUser($bk)->allows('create', [PermissionLetter::class, $sickPermission]));
        $expiredPermission = SantriPermission::factory()->create([
            'regulation_status' => RegulationStatus::KADALUARSA(),
            'is_due' => true,
            'permission_status' => false,
            'actual_finished_date' => null,
        ]);
        $this->assertFalse(Gate::forUser($bk)->allows('create', [PermissionLetter::class, $expiredPermission]));

        $this->assertFalse(Gate::forUser($dok)->allows('update', $sickLetter));
        $this->assertFalse(Gate::forUser($kamtib)->allows('update', $sickLetter));
        $this->assertFalse(Gate::forUser($bk)->allows('update', $sickLetter));

        $this->assertFalse(Gate::forUser($dok)->allows('print', $sickLetter));
        $this->assertFalse(Gate::forUser($kamtib)->allows('print', $sickLetter));
        $this->assertTrue(Gate::forUser($bk)->allows('print', $sickLetter));

        $this->assertFalse(Gate::forUser($dok)->allows('delete', $sickLetter));
        $this->assertFalse(Gate::forUser($kamtib)->allows('delete', $sickLetter));
        $this->assertFalse(Gate::forUser($bk)->allows('delete', $sickLetter));
        $this->assertTrue(Gate::forUser($bk)->allows('revoke', $sickLetter));

        $admin = $this->makeUserWithRole('admin');
        $this->assertTrue(Gate::forUser($admin)->allows('create', [PermissionLetter::class, $sickPermission]));
        $this->assertFalse(Gate::forUser($admin)->allows('create', [PermissionLetter::class, $expiredPermission]));
        $this->assertTrue(Gate::forUser($admin)->allows('update', $sickLetter));
        $this->assertTrue(Gate::forUser($admin)->allows('delete', $sickLetter));
        $this->assertTrue(Gate::forUser($admin)->allows('revoke', $sickLetter));
    }
}
