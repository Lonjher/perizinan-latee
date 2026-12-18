<?php

namespace App\Policies;

use App\Models\PermissionLetter;
use App\Models\SantriPermission;
use App\Models\User;

class PermissionLetterPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('permission-letters.view');
    }

    public function view(User $user, PermissionLetter $letter): bool
    {
        return $user->can('permission-letters.view');
    }

    public function create(User $user, ?SantriPermission $permission = null): bool
    {
        if (! $user->can('permission-letters.create')) {
            return false;
        }

        if ($permission !== null) {
            if ($permission->actual_finished_date !== null || $permission->regulation_status->isTerminal()) {
                return false;
            }
        }

        if ($user->hasRole('kamtib')) {
            return true;
        }

        if ($user->hasRole('dok')) {
            return $permission === null || (bool) $permission->is_sick;
        }

        return false;
    }

    public function print(User $user, PermissionLetter $letter): bool
    {
        if (! $user->can('permission-letters.print')) {
            return false;
        }

        if ($user->hasRole('kamtib')) {
            return true;
        }

        return $user->hasRole('dok') && (bool) $letter->permission?->is_sick;
    }

    public function delete(User $user, PermissionLetter $letter): bool
    {
        return $user->can('permission-letters.delete') && $user->hasRole('kamtib');
    }
}