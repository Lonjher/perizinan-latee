<?php

use App\Models\User;
use App\Services\DashboardService;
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
