<?php

use App\Enums\RegulationStatus;
use App\Models\Area;
use App\Models\FormalInstitution;
use App\Models\FormalInstitutionClass;
use App\Models\PermissionLetter;
use App\Models\Santri;
use App\Models\SantriPermission;
use App\Models\User;
use App\Services\DashboardService;
use Carbon\CarbonImmutable;
use Database\Seeders\PermissionRoleSeeder;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $this->seed(PermissionRoleSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('admin');
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('admin dashboard summary counts active users without a soft delete column', function () {
    User::factory()->create(['is_active' => true]);

    $service = app(DashboardService::class);
    $summary = $service->adminSummary($service->resolvePeriod('all'));

    expect($summary['master']['active_users'])->toBe(1);
});

test('BK summary counts only current unprinted letters and separates rooms by area id', function () {
    CarbonImmutable::setTestNow('2026-12-31 12:00:00');

    try {
        $institution = FormalInstitution::factory()->create();
        $class = FormalInstitutionClass::factory()->create([
            'formal_institution_id' => $institution->id,
        ]);
        $firstArea = Area::factory()->create(['name' => 'Same Area']);
        $secondArea = Area::factory()->create(['name' => 'Same Area']);

        $permissions = [];
        foreach ([$firstArea, $secondArea] as $area) {
            $santri = Santri::factory()->create([
                'area_id' => $area->id,
                'formal_institution_class_id' => $class->id,
                'room_number' => '7',
            ]);
            $permissions[] = SantriPermission::factory()->create([
                'santri_id' => $santri->id,
                'start_date' => '2026-12-31',
                'last_date' => '2027-01-02',
                'effective_end_date' => '2027-01-02',
                'regulation_status' => RegulationStatus::AKTIF(),
                'is_due' => false,
            ]);
        }

        $todayLetter = PermissionLetter::factory()->create([
            'santri_permission_id' => $permissions[0]->id,
            'formal_institution_id' => $institution->id,
            'status' => true,
            'print_count' => 0,
        ]);
        $revokedLetter = PermissionLetter::factory()->create([
            'santri_permission_id' => $permissions[0]->id,
            'formal_institution_id' => $institution->id,
            'status' => false,
            'print_count' => 0,
        ]);
        $outsidePeriodLetter = PermissionLetter::factory()->create([
            'santri_permission_id' => $permissions[1]->id,
            'formal_institution_id' => $institution->id,
            'status' => true,
            'print_count' => 0,
        ]);
        PermissionLetter::query()->whereKey($outsidePeriodLetter->id)->update([
            'created_at' => '2026-12-30 12:00:00',
        ]);

        $service = app(DashboardService::class);
        $summary = $service->bkSummary(
            $service->resolvePeriod('custom', '2026-12-31', '2026-12-31')
        );
        $allTimeSummary = $service->bkSummary($service->resolvePeriod('all'));
        $sameNamedRooms = array_filter(
            $allTimeSummary['room_breakdown'],
            fn (array $room): bool => $room['area_name'] === 'Same Area' && $room['room_number'] === '7'
        );

        expect($summary['kpi']['unprinted_letters'])->toBe(1)
            ->and(count($sameNamedRooms))->toBe(2);
    } finally {
        CarbonImmutable::setTestNow();
    }
});
