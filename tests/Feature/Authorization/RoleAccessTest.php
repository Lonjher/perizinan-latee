<?php

namespace Tests\Feature\Authorization;

use App\Models\Anamnesia;
use App\Models\Santri;
use App\Models\SantriImport;
use App\Models\SantriPermission;
use App\Models\SantriPermissionType;
use App\Models\ServiceType;
use App\Models\User;
use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionRoleSeeder::class);
    }

    public function test_kamtib_can_manage_permission_types(): void
    {
        $kamtib = $this->userWithRole('kamtib');

        $this->actingAs($kamtib)->get(route('master.permission-types.index'))->assertOk();

        Livewire::actingAs($kamtib)
            ->test('master.permission-types.create')
            ->set('name', 'Permission Type')
            ->call('save')
            ->assertHasNoErrors();

        $type = SantriPermissionType::query()->where('name', 'Permission Type')->firstOrFail();

        Livewire::actingAs($kamtib)
            ->test('master.permission-types.edit')
            ->call('load', $type->id)
            ->set('name', 'Updated Permission Type')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($kamtib)
            ->test('pages::master.permission-types.index')
            ->call('delete', $type->id)
            ->assertHasNoErrors();

        $this->assertSoftDeleted('santri_permission_types', ['id' => $type->id]);
    }

    public function test_dok_can_manage_service_types_and_anamnesias(): void
    {
        $dok = $this->userWithRole('dok');

        $this->actingAs($dok)->get(route('master.service-types.index'))->assertOk();
        $this->actingAs($dok)->get(route('master.anamnesias.index'))->assertOk();

        Livewire::actingAs($dok)
            ->test('master.service-types.create')
            ->set('form.name', 'Medical Service')
            ->call('save')
            ->assertHasNoErrors();

        $serviceType = ServiceType::query()->where('name', 'Medical Service')->firstOrFail();

        Livewire::actingAs($dok)
            ->test('master.service-types.edit')
            ->call('load', $serviceType->id)
            ->set('form.name', 'Updated Medical Service')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($dok)
            ->test('pages::master.service-types.index')
            ->call('delete', $serviceType->id)
            ->assertHasNoErrors();
        $this->assertSoftDeleted('service_types', ['id' => $serviceType->id]);

        Livewire::actingAs($dok)
            ->test('master.anamnesias.create')
            ->set('name', 'Medical Symptom')
            ->call('save')
            ->assertHasNoErrors();

        $anamnesia = Anamnesia::query()->where('name', 'Medical Symptom')->firstOrFail();

        Livewire::actingAs($dok)
            ->test('master.anamnesias.edit')
            ->call('load', $anamnesia->id)
            ->set('name', 'Updated Medical Symptom')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($dok)
            ->test('pages::master.anamnesias.index')
            ->call('delete', $anamnesia->id)
            ->assertHasNoErrors();
        $this->assertSoftDeleted('anamnesias', ['id' => $anamnesia->id]);
    }

    public function test_livewire_actions_recheck_authorization_on_each_request(): void
    {
        $dok = $this->userWithRole('dok');
        $permission = SantriPermission::factory()->create();

        Livewire::actingAs($dok)
            ->test('master.permission-types.create')
            ->set('name', 'Unauthorized Type')
            ->call('save')
            ->assertForbidden();

        Livewire::actingAs($dok)
            ->test('permissions.edit')
            ->call('load', $permission->id)
            ->assertForbidden();

        Livewire::actingAs($dok)
            ->test('pages::permission-letters.index')
            ->call('startExport')
            ->assertForbidden();

        Livewire::actingAs($dok)
            ->test('pages::permission-letters.index')
            ->call('processNextExport')
            ->assertForbidden();

        $santri = Santri::factory()->create();
        $import = SantriImport::query()->create([
            'status' => 'processing',
            'total_rows' => 1,
            'created_santri_ids' => [$santri->id],
        ]);

        Livewire::actingAs($dok)
            ->test('master.santris.import-progress')
            ->set('importId', $import->id)
            ->set('cancelMode', 'rollback')
            ->call('confirmCancel')
            ->assertForbidden();

        $this->assertDatabaseHas('santri_imports', ['id' => $import->id, 'status' => 'processing']);
        $this->assertDatabaseHas('santris', ['id' => $santri->id]);

        $bk = $this->userWithRole('bk');
        Livewire::actingAs($bk)
            ->test('pages::permission-letters.index')
            ->call('startExport')
            ->assertHasErrors('exportInstitutionIds');
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
