<?php

namespace App\Providers;

use App\Models\PermissionExtension;
use App\Models\PermissionLetter;
use App\Models\SantriPermission;
use App\Models\SantriViolation;
use App\Models\User;
use App\Policies\PermissionExtensionPolicy;
use App\Policies\PermissionLetterPolicy;
use App\Policies\SantriPermissionPolicy;
use App\Policies\SantriViolationPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        
        Gate::before(
            fn (User $user, string $ability): ?bool => $user->hasRole('admin') ? true : null
        );
        
        Gate::policy(SantriPermission::class, SantriPermissionPolicy::class);
        Gate::policy(PermissionExtension::class, PermissionExtensionPolicy::class);
        Gate::policy(SantriViolation::class, SantriViolationPolicy::class);
        Gate::policy(PermissionLetter::class, PermissionLetterPolicy::class);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
