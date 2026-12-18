<?php

namespace App\Policies;

use App\Models\SantriPermission;
use App\Models\User;

class SantriPermissionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('permissions.view');
    }

    public function view(User $user, SantriPermission $permission): bool
    {
        return $user->can('permissions.view');
    }

    public function create(User $user): bool
    {
        return $user->can('permissions.create');
    }

    public function update(User $user, SantriPermission $permission): bool
    {
        if (! $user->can('permissions.update')) {
            return false;
        }

        if ($user->hasRole('kamtib')) {
            return true;
        }

        if ($user->hasRole('dok')) {
            return (bool) $permission->is_sick && $permission->actual_finished_date === null;
        }

        return false;
    }

    public function verify(User $user, SantriPermission $permission): bool
    {
        return $user->can('permissions.verify') && $user->hasRole('kamtib');
    }

    public function finish(User $user, SantriPermission $permission): bool
    {
        if ($permission->actual_finished_date !== null || ! $user->can('permissions.finish')) {
            return false;
        }

        if ($user->hasRole('kamtib')) {
            return true;
        }

        return $user->hasRole('dok') && (bool) $permission->is_sick;
    }

    public function delete(User $user, SantriPermission $permission): bool
    {
        return $user->can('permissions.delete') && $user->hasRole('kamtib');
    }
}