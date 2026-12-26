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
        if (! $user->can('permission-letters.create') || ! $user->hasRole('bk')) {
            return false;
        }

        if ($permission !== null) {
            if ($permission->actual_finished_date !== null || $permission->regulation_status->isTerminal()) {
                return false;
            }
        }

        return true;
    }

    public function update(User $user, PermissionLetter $letter): bool
    {
        return $user->can('permission-letters.update') && $user->hasRole('bk');
    }

    public function print(User $user, PermissionLetter $letter): bool
    {
        return $user->can('permission-letters.print') && $user->hasRole('bk');
    }

    public function delete(User $user, PermissionLetter $letter): bool
    {
        return $user->can('permission-letters.delete') && $user->hasRole('bk');
    }
}