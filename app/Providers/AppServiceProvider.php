<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        RateLimiter::for('rfq-submissions', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
        Gate::define('view-rfq-inbox', fn (User $actor): bool => $actor->status === 'active'
            && in_array($actor->role, ['admin', 'management', 'supervisor'], true));
        Gate::define('edit-rfq-services', fn (User $actor): bool => $actor->status === 'active'
            && in_array($actor->role, config('operationPortal.rfq_service_editor_roles'), true));

        Gate::define('view-internal-projects', fn (User $actor): bool => in_array($actor->role, config('operationPortal.internal_project_roles'), true));
        Gate::define('manage-project', fn (User $actor): bool => in_array($actor->role, ['admin', 'management'], true));
        Gate::define('publish-project', fn (User $actor): bool => in_array($actor->role, ['admin', 'management', 'supervisor'], true));

        Gate::define('manage-staff-directory', fn (User $actor): bool => $actor->managesStaff());
        Gate::define('manage-staff', fn (User $actor, User $staff): bool => $actor->canManageStaffRole($staff->role));
        Gate::define('view-staff', fn (User $actor, User $staff): bool => $actor->is($staff)
            || $actor->canManageStaffRole($staff->role));
    }
}
