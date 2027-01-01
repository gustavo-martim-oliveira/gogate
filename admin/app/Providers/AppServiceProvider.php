<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
        Gate::before(function (User $user, string $ability): ?bool {
            if ($user->hasRole('Super Admin')) {
                return true;
            }

            // Preserve full access only for legacy/bootstrap admin users without an assigned role.
            if ($user->is_admin && ! $user->roles()->exists()) {
                return true;
            }

            return null;
        });

        Gate::define('access-admin', fn (User $user): bool => (bool) $user->is_admin
            || $user->roles()->exists());
    }
}
