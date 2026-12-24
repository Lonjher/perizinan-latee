<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class ImpersonationService
{
    public const SESSION_ADMIN_ID = 'impersonation.admin_id';

    public const SESSION_STARTED_AT = 'impersonation.started_at';

    /**
     * Role yang diizinkan menggunakan fitur switch akun (dicocokkan lowercase).
     *
     * @var array<int, string>
     */
    private const ALLOWED_ADMIN_ROLES = [
        'admin',
        'super admin',
        'super-admin',
    ];

    public function isImpersonating(): bool
    {
        return session()->has(self::SESSION_ADMIN_ID);
    }

    public function impersonatorId(): ?int
    {
        $id = session()->get(self::SESSION_ADMIN_ID);

        return is_numeric($id) ? (int) $id : null;
    }

    public function impersonator(): ?User
    {
        $id = $this->impersonatorId();

        return $id ? User::query()->find($id) : null;
    }

    /**
     * Mengembalikan pengguna asli (Admin jika sedang switch akun, atau user login saat ini).
     */
    public function realActor(): ?User
    {
        return $this->isImpersonating()
            ? $this->impersonator()
            : Auth::user();
    }

    public function isAdmin(User $user): bool
    {
        $roles = $user->getRoleNames()
            ->map(fn (string $role) => strtolower(trim($role)))
            ->all();

        return ! empty(array_intersect(self::ALLOWED_ADMIN_ROLES, $roles));
    }

    public function canUseSwitcher(): bool
    {
        $actor = $this->realActor();

        return $actor !== null && (bool) $actor->is_active && $this->isAdmin($actor);
    }

    public function canImpersonate(User $actor, User $target): bool
    {
        if (! $actor->is_active || ! $this->isAdmin($actor)) {
            return false;
        }

        if ($actor->id === $target->id) {
            return false;
        }

        if (! $target->is_active) {
            return false;
        }

        // Batasi agar tidak beralih ke akun admin lain demi kejelasan audit
        if ($this->isAdmin($target)) {
            return false;
        }

        return true;
    }

    public function start(Request $request, User $target): void
    {
        $actor = $this->realActor();

        if (! $actor || ! $this->canImpersonate($actor, $target)) {
            abort(403, 'Anda tidak diizinkan beralih ke akun ini.');
        }

        $previousUserId = Auth::id();

        // Simpan ID admin asli hanya pada perpindahan pertama (re-switch tetap mengacu ke admin asli)
        if (! $this->isImpersonating()) {
            $request->session()->put(self::SESSION_ADMIN_ID, $actor->id);
            $request->session()->put(self::SESSION_STARTED_AT, now()->toIso8601String());
        }

        $passwordHashKey = 'password_hash_' . Auth::getDefaultDriver();

        Auth::login($target, remember: false);

        // Sinkronisasi hash agar middleware AuthenticateSession tidak memutus sesi di request berikutnya
        if ($request->session()->has($passwordHashKey)) {
            $request->session()->put($passwordHashKey, $target->getAuthPassword());
        }

        $request->session()->regenerate();
        $request->session()->regenerateToken();

        Log::info('Impersonation started', [
            'admin_id' => $actor->id,
            'admin_email' => $actor->email,
            'previous_user_id' => $previousUserId,
            'target_id' => $target->id,
            'target_email' => $target->email,
            'ip' => $request->ip(),
        ]);
    }

    public function leave(Request $request): ?User
    {
        if (! $this->isImpersonating()) {
            return null;
        }

        $currentUser = Auth::user();
        $admin = $this->impersonator();

        $request->session()->forget([
            self::SESSION_ADMIN_ID,
            self::SESSION_STARTED_AT,
        ]);

        // Jika akun admin asli sudah tidak ada / nonaktif / dicabut rolenya, paksa logout
        if (! $admin || ! $admin->is_active || ! $this->isAdmin($admin)) {
            Log::warning('Impersonation ended with forced logout (admin invalid/inactive)', [
                'impersonated_user_id' => $currentUser?->id,
                'ip' => $request->ip(),
            ]);

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return null;
        }

        $passwordHashKey = 'password_hash_' . Auth::getDefaultDriver();

        Auth::login($admin, remember: false);

        if ($request->session()->has($passwordHashKey)) {
            $request->session()->put($passwordHashKey, $admin->getAuthPassword());
        }

        $request->session()->regenerate();
        $request->session()->regenerateToken();

        Log::info('Impersonation ended', [
            'admin_id' => $admin->id,
            'admin_email' => $admin->email,
            'previous_target_id' => $currentUser?->id,
            'ip' => $request->ip(),
        ]);

        return $admin;
    }
}