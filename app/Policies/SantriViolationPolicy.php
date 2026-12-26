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
        return false;
    }

    public function update(User $user, SantriViolation $violation): bool
    {
        return false;
    }

    public function verify(User $user, SantriViolation $violation): bool
    {
        return false;
    }

    public function delete(User $user, SantriViolation $violation): bool
    {
        return false;
    }
}