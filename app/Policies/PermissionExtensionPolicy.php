<?php

namespace App\Policies;

use App\Enums\RegulationStatus;
use App\Models\PermissionExtension;
use App\Models\SantriPermission;
use App\Models\User;

class PermissionExtensionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin') || $user->can('permission-extensions.view');
    }

    public function view(User $user, PermissionExtension $extension): bool
    {
        return $user->hasRole('admin') || $user->can('permission-extensions.view');
    }

    public function create(User $user, ?SantriPermission $permission = null): bool
    {
        if (! $user->hasRole('admin')
            && (! $user->can('permission-extensions.create') || ! $user->hasRole('kamtib'))) {
            return false;
        }

        if ($permission !== null) {
            if (
                $permission->isFinished()
                || ! $permission->regulation_status->equals(
                    RegulationStatus::AKTIF(),
                    RegulationStatus::KADALUARSA()
                )
            ) {
                return false;
            }

            if ((bool) $permission->is_sick && ! (bool) $permission->is_home) {
                return false;
            }
        }

        return true;
    }

    public function update(User $user, PermissionExtension $extension): bool
    {
        $permission = $extension->permission;
        if (
            ! $permission
            || $permission->isFinished()
            || ! $permission->regulation_status->equals(
                RegulationStatus::AKTIF(),
                RegulationStatus::KADALUARSA()
            )
        ) {
            return false;
        }

        return $user->hasRole('admin')
            || ($user->can('permission-extensions.update') && $user->hasRole('kamtib'));
    }

    public function delete(User $user, PermissionExtension $extension): bool
    {
        $permission = $extension->permission;
        if (
            ! $permission
            || $permission->isFinished()
            || ! $permission->regulation_status->equals(
                RegulationStatus::AKTIF(),
                RegulationStatus::KADALUARSA()
            )
        ) {
            return false;
        }

        return $user->hasRole('admin')
            || ($user->can('permission-extensions.delete') && $user->hasRole('kamtib'));
    }
}
