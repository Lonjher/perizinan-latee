<?php

namespace App\Livewire\Concerns;

trait AuthorizesAdmin
{
    protected function authorizeAdmin(): void
    {
        $this->authorizeAdminOr();
    }

    protected function authorizeAdminOr(string ...$roles): void
    {
        abort_unless(auth()->user()?->hasAnyRole(array_merge(['admin'], $roles)), 403);
    }
}
