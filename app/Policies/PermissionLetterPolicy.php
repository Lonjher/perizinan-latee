<?php

namespace App\Policies;

use App\Models\PermissionLetter;
use App\Models\SantriPermission;
use App\Models\User;

class PermissionLetterPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin') || $user->can('permission-letters.view');
    }

    public function view(User $user, PermissionLetter $letter): bool
    {
        return $user->hasRole('admin') || $user->can('permission-letters.view');
    }

    public function create(User $user, ?SantriPermission $permission = null): bool
    {
        if (! $user->hasRole('admin')
            && (! $user->can('permission-letters.create') || ! $user->hasRole('bk'))) {
            return false;
        }

        if ($permission !== null) {
            if (! $permission->isEffectivelyActive()) {
                return false;
            }
        }

        return true;
    }

    public function update(User $user, PermissionLetter $letter): bool
    {
        return $user->hasRole('admin');
    }

    public function print(User $user, ?PermissionLetter $letter = null): bool
    {
        return $user->hasRole('admin')
            || ($user->can('permission-letters.print') && $user->hasRole('bk'));
    }

    public function revoke(User $user, PermissionLetter $letter): bool
    {
        return (bool) $letter->status
            && ($user->hasRole('admin')
                || ($user->can('permission-letters.revoke') && $user->hasRole('bk')));
    }

    public function delete(User $user, PermissionLetter $letter): bool
    {
        return $user->hasRole('admin');
    }
}
