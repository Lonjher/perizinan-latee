<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ImpersonationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ImpersonationController extends Controller
{
    public function start(
        Request $request,
        User $user,
        ImpersonationService $service,
    ): RedirectResponse {
        $service->start($request, $user);

        return redirect()->route('dashboard');
    }

    public function leave(
        Request $request,
        ImpersonationService $service,
    ): RedirectResponse {
        $admin = $service->leave($request);

        if (! $admin) {
            return redirect()->route('login');
        }

        return redirect()->route('dashboard');
    }
}