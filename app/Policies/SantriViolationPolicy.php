<?php

namespace App\Policies;

use App\Models\SantriViolation;
use App\Models\User;

class SantriViolationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('violations.view');
    }

    public function view(User $user, SantriViolation $violation): bool
    {
        return $user->can('violations.view');
    }

    public function create(User $user): bool
    {
        return $user->can('violations.create');
    }

    public function update(User $user, SantriViolation $violation): bool
    {
        return $user->can('violations.update');
    }

    public function verify(User $user, SantriViolation $violation): bool
    {
        return $user->can('violations.verify') && $user->hasRole('kamtib');
    }

    public function delete(User $user, SantriViolation $violation): bool
    {
        return $user->can('violations.delete') && $user->hasRole('kamtib');
    }
}