<?php

namespace App\Policies;

use App\Models\PermissionExtension;
use App\Models\SantriPermission;
use App\Models\User;

class PermissionExtensionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('permission-extensions.view');
    }

    public function view(User $user, PermissionExtension $extension): bool
    {
        return $user->can('permission-extensions.view');
    }

    public function create(User $user, ?SantriPermission $permission = null): bool
    {
        if (! $user->can('permission-extensions.create')) {
            return false;
        }

        if ($permission !== null) {
            if ($permission->actual_finished_date !== null || $permission->regulation_status->isTerminal()) {
                return false;
            }
        }

        if ($user->hasAnyRole(['kamtib', 'bk'])) {
            return true;
        }

        if ($user->hasRole('dok')) {
            return $permission === null || (bool) $permission->is_sick;
        }

        return false;
    }

    public function delete(User $user, PermissionExtension $extension): bool
    {
        return $user->can('permission-extensions.delete') && $user->hasRole('kamtib');
    }
}