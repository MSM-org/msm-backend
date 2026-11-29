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
        Gate::define('manage-staff-directory', fn (User $actor): bool => $actor->managesStaff());
        Gate::define('manage-staff', fn (User $actor, User $staff): bool => $actor->canManageStaffRole($staff->role));
        Gate::define('view-staff', fn (User $actor, User $staff): bool => $actor->is($staff)
            || $actor->canManageStaffRole($staff->role));
    }
}
