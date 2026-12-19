<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionRoleSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $guard = config('auth.defaults.guard', 'web');

        $permissions = [
            // SantriPermission
            'permissions.view',
            'permissions.create',
            'permissions.update',
            'permissions.verify',
            'permissions.finish',
            'permissions.delete',

            // PermissionExtension
            'permission-extensions.view',
            'permission-extensions.create',
            'permission-extensions.delete',

            // SantriViolation
            'violations.view',
            'violations.create',
            'violations.update',
            'violations.verify',
            'violations.delete',

            // PermissionLetter
            'permission-letters.view',
            'permission-letters.create',
            'permission-letters.print',
            'permission-letters.delete',
        ];

        foreach ($permissions as $name) {
            Permission::findOrCreate($name, $guard);
        }

        $admin = Role::findOrCreate('admin', $guard);
        $dok = Role::findOrCreate('dok', $guard);
        $kamtib = Role::findOrCreate('kamtib', $guard);
        $bk = Role::findOrCreate('bk', $guard);

        $admin->syncPermissions($permissions);
        $dok->syncPermissions([
            'permissions.view',
            'permissions.create',
            'permissions.update',
            'permissions.finish',
            'permission-extensions.view',
            'permission-extensions.create',
            'permission-letters.view',
            'permission-letters.create',
            'permission-letters.print',
        ]);

        $kamtib->syncPermissions($permissions);

        $bk->syncPermissions([
            'permissions.view',
            'permissions.create',
            'permission-extensions.view',
            'permission-extensions.create',
            'violations.view',
            'violations.create',
            'violations.update',
            'permission-letters.view',
        ]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}