<?php

namespace Tests\Feature\Requests;

use App\Enums\RegulationStatus;
use App\Http\Requests\FinishSantriPermissionRequest;
use App\Http\Requests\StorePermissionExtensionRequest;
use App\Http\Requests\StoreSantriPermissionRequest;
use App\Models\Santri;
use App\Models\SantriPermission;
use App\Models\User;
use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SantriPermissionFormRequestsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionRoleSeeder::class);

        Route::middleware('auth')->group(function (): void {
            Route::post('/_test/permissions', function (StoreSantriPermissionRequest $request): JsonResponse {
                return response()->json(['ok' => true], 200);
            });

            Route::post('/_test/permissions/{permission}/extensions', function (
                StorePermissionExtensionRequest $request,
                SantriPermission $permission
            ): JsonResponse {
                return response()->json(['ok' => true, 'permission_id' => $permission->id], 200);
            });

            Route::post('/_test/permissions/{permission}/finish', function (
                FinishSantriPermissionRequest $request,
                SantriPermission $permission
            ): JsonResponse {
                return response()->json(['ok' => true, 'permission_id' => $permission->id], 200);
            });
        });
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
            'start_date' => '2026-12-10',
            'last_date' => '2026-12-15',
            'effective_end_date' => '2026-12-15',
            'regulation_status' => RegulationStatus::AKTIF(),
            'is_due' => false,
            'actual_finished_date' => $finished ? '2026-12-14' : null,
        ]);
    }

    public function test_store_santri_permission_request_authorization_by_role(): void
    {
        $santri = Santri::factory()->create();
        $payload = [
            'santri_id' => $santri->id,
            'is_sick' => false,
            'is_home' => true,
            'start_date' => '2026-12-18',
            'last_date' => '2026-12-21',
        ];

        foreach (['dok', 'kamtib', 'bk'] as $role) {
            $user = $this->makeUserWithRole($role);

            $this->actingAs($user)
                ->postJson('/_test/permissions', $payload)
                ->assertStatus(200);
        }
    }

    public function test_store_permission_extension_request_authorization_by_role_and_domain(): void
    {
        $dok = $this->makeUserWithRole('dok');
        $kamtib = $this->makeUserWithRole('kamtib');
        $bk = $this->makeUserWithRole('bk');

        $sickPermission = $this->makePermission(isSick: true, finished: false);
        $nonSickPermission = $this->makePermission(isSick: false, finished: false);
        $finishedSickPermission = $this->makePermission(isSick: true, finished: true);

        $payload = [
            'last_new_permission_date' => '2026-12-22',
            'submission_method' => 'offline',
        ];

        // DOK: boleh untuk izin sakit aktif, 403 untuk non-sakit / sudah selesai
        $this->actingAs($dok)
            ->postJson("/_test/permissions/{$sickPermission->id}/extensions", $payload)
            ->assertStatus(200);

        $this->actingAs($dok)
            ->postJson("/_test/permissions/{$nonSickPermission->id}/extensions", $payload)
            ->assertStatus(403);

        $this->actingAs($dok)
            ->postJson("/_test/permissions/{$finishedSickPermission->id}/extensions", $payload)
            ->assertStatus(403);

        // BK: boleh untuk izin aktif (sakit & non-sakit), 403 untuk yang sudah selesai
        $this->actingAs($bk)
            ->postJson("/_test/permissions/{$nonSickPermission->id}/extensions", $payload)
            ->assertStatus(200);

        $this->actingAs($bk)
            ->postJson("/_test/permissions/{$finishedSickPermission->id}/extensions", $payload)
            ->assertStatus(403);

        // KAMTIB: boleh untuk izin aktif, 403 untuk yang sudah selesai
        $this->actingAs($kamtib)
            ->postJson("/_test/permissions/{$nonSickPermission->id}/extensions", $payload)
            ->assertStatus(200);

        $this->actingAs($kamtib)
            ->postJson("/_test/permissions/{$finishedSickPermission->id}/extensions", $payload)
            ->assertStatus(403);
    }

    public function test_finish_santri_permission_request_authorization_by_role_and_domain(): void
    {
        $dok = $this->makeUserWithRole('dok');
        $kamtib = $this->makeUserWithRole('kamtib');
        $bk = $this->makeUserWithRole('bk');

        $sickPermission = $this->makePermission(isSick: true, finished: false);
        $nonSickPermission = $this->makePermission(isSick: false, finished: false);
        $finishedPermission = $this->makePermission(isSick: true, finished: true);

        $payload = [
            'actual_finished_date' => '2026-12-18',
        ];

        // DOK: boleh untuk izin sakit aktif, 403 untuk non-sakit / sudah selesai
        $this->actingAs($dok)
            ->postJson("/_test/permissions/{$sickPermission->id}/finish", $payload)
            ->assertStatus(200);

        $this->actingAs($dok)
            ->postJson("/_test/permissions/{$nonSickPermission->id}/finish", $payload)
            ->assertStatus(403);

        $this->actingAs($dok)
            ->postJson("/_test/permissions/{$finishedPermission->id}/finish", $payload)
            ->assertStatus(403);

        // KAMTIB: boleh untuk izin aktif, 403 untuk yang sudah selesai
        $this->actingAs($kamtib)
            ->postJson("/_test/permissions/{$nonSickPermission->id}/finish", $payload)
            ->assertStatus(200);

        $this->actingAs($kamtib)
            ->postJson("/_test/permissions/{$finishedPermission->id}/finish", $payload)
            ->assertStatus(403);

        // BK: selalu 403
        $this->actingAs($bk)
            ->postJson("/_test/permissions/{$sickPermission->id}/finish", $payload)
            ->assertStatus(403);

        $this->actingAs($bk)
            ->postJson("/_test/permissions/{$nonSickPermission->id}/finish", $payload)
            ->assertStatus(403);
    }
}