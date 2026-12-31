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
            'permission-extensions.update',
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
            'permission-letters.update',
            'permission-letters.print',
            'permission-letters.delete',
            'permission-letters.revoke',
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
            'permissions.create', // Dibatasi policy hanya is_sick = true
            'permissions.update', // Dibatasi policy hanya is_sick = true
            'permissions.finish', // Dibatasi policy hanya is_sick = true
            'permissions.delete', // Dibatasi policy hanya is_sick = true
            'permission-extensions.view',
            'permission-letters.view',
            'violations.view',
        ]);

        $kamtib->syncPermissions([
            'permissions.view',
            'permissions.create', // Dibatasi policy hanya is_sick = false
            'permissions.update',
            'permissions.verify',
            'permissions.finish',
            'permissions.delete',
            'violations.verify',
            'permission-extensions.view',
            'permission-extensions.create',
            'permission-extensions.update',
            'permission-extensions.delete',
            'permission-letters.view',
            'violations.view',
        ]);

        $bk->syncPermissions([
            'permissions.view',
            'permission-extensions.view',
            'permission-letters.view',
            'permission-letters.create',
            'permission-letters.print',
            'permission-letters.revoke',
            'violations.view',
        ]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
