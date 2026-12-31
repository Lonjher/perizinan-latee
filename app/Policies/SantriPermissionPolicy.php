<?php

namespace App\Policies;

use App\Enums\RegulationStatus;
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

    public function create(User $user, ?bool $isSick = null): bool
    {
        if (! $user->can('permissions.create')) {
            return false;
        }

        if ($user->hasRole('dok')) {
            return $isSick === null || $isSick === true;
        }

        if ($user->hasRole('kamtib')) {
            return $isSick === null || $isSick === false;
        }

        return false;
    }

    public function update(User $user, SantriPermission $permission): bool
    {
        if (! $user->can('permissions.update')) {
            return false;
        }

        if ($permission->isFinished()) {
            return false;
        }

        if ($user->hasRole('kamtib')) {
            return ! (bool) $permission->is_sick;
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
        if (
            $permission->isFinished()
            || ! $permission->regulation_status->equals(RegulationStatus::AKTIF())
            || ! $user->can('permissions.finish')
        ) {
            return false;
        }

        $isSickNonHome = (bool) $permission->is_sick && ! (bool) $permission->is_home;

        if ($isSickNonHome) {
            return $user->hasRole('dok');
        }

        return $user->hasRole('kamtib');
    }

    public function delete(User $user, SantriPermission $permission): bool
    {
        if (! $user->can('permissions.delete') || $permission->isFinished()) {
            return false;
        }

        if ($user->hasRole('kamtib')) {
            return ! (bool) $permission->is_sick;
        }

        if ($user->hasRole('dok')) {
            return (bool) $permission->is_sick;
        }

        return false;
    }
}