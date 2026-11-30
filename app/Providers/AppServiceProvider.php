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
        Gate::define('view-internal-projects', fn (User $actor): bool => in_array($actor->role, config('operationPortal.internal_project_roles'), true));
        Gate::define('manage-project', fn (User $actor): bool => in_array($actor->role, ['admin', 'management'], true));
        Gate::define('publish-project', fn (User $actor): bool => in_array($actor->role, ['admin', 'management', 'supervisor'], true));

        Gate::define('manage-staff-directory', fn (User $actor): bool => $actor->managesStaff());
        Gate::define('manage-staff', fn (User $actor, User $staff): bool => $actor->canManageStaffRole($staff->role));
        Gate::define('view-staff', fn (User $actor, User $staff): bool => $actor->is($staff)
            || $actor->canManageStaffRole($staff->role));
    }
}
