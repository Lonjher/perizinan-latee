<?php

namespace App\Policies;

use App\Models\SantriViolation;
use App\Models\User;

class SantriViolationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin') || $user->can('violations.view');
    }

    public function view(User $user, SantriViolation $violation): bool
    {
        return $user->hasRole('admin') || $user->can('violations.view');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function update(User $user, SantriViolation $violation): bool
    {
        return $user->hasRole('admin');
    }

    public function verify(User $user, SantriViolation $violation): bool
    {
        if ($violation->is_verified) {
            return false;
        }

        return $user->hasRole('admin')
            || ($user->hasRole('kamtib') && $user->can('violations.verify'));
    }

    public function rollback(User $user, SantriViolation $violation): bool
    {
        if (! $violation->is_verified) {
            return false;
        }

        return $user->hasRole('admin')
            || ($user->hasRole('kamtib') && $user->can('violations.verify'));
    }

    public function delete(User $user, SantriViolation $violation): bool
    {
        return $user->hasRole('admin');
    }
}
