<?php

namespace App\Providers;

use App\Models\DailySiteReport;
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
        Gate::define('manage-project-assignments', fn (User $actor): bool => $actor->assignableProjectStaffRoles() !== []);
        Gate::define('create-site-reports', fn (User $actor): bool => $actor->role === 'technician');
        Gate::define('approve-site-reports', fn (User $actor): bool => $actor->can('manage-project-assignments'));
        Gate::define('list-site-reports', fn (User $actor): bool => $actor->canAny(['create-site-reports', 'approve-site-reports']));
        Gate::define('write-site-report', fn (User $actor, DailySiteReport $report): bool => $actor->can('create-site-reports')
            && $report->technician_id === $actor->id);
        Gate::define('manage-site-reports', fn (User $actor): bool => in_array($actor->role, ['admin', 'management'], true));
        Gate::define('edit-site-report', fn (User $actor, DailySiteReport $report): bool => $actor->can('manage-site-reports') || $actor->can('write-site-report', $report));
        Gate::define('view-site-report', fn (User $actor, DailySiteReport $report): bool => $actor->can('edit-site-report', $report)
            || ($report->status !== 'draft' && $actor->can('approve-site-reports')));
        Gate::define('publish-project', fn (User $actor): bool => in_array($actor->role, ['admin', 'management', 'supervisor'], true));

        Gate::define('manage-staff-directory', fn (User $actor): bool => $actor->managesStaff());
        Gate::define('manage-staff', fn (User $actor, User $staff): bool => $actor->canManageStaffRole($staff->role));
        Gate::define('view-staff', fn (User $actor, User $staff): bool => $actor->is($staff)
            || $actor->canManageStaffRole($staff->role));
    }
}
