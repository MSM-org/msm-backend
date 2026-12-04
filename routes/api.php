<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DailySiteReportController;
use App\Http\Controllers\ProjectAssignmentController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\RfqController;
use App\Http\Controllers\RfqServiceController;
use App\Http\Controllers\StaffController;
use App\Http\Middleware\AuthenticateOperatingPortalCookie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::controller(ProjectController::class)->prefix('projects')->group(function (): void {
    Route::get('/', 'publishedIndex');
    Route::get('{id}', 'publishedShow')->whereNumber('id');
});

Route::get('rfq-services', [RfqServiceController::class, 'publishedIndex']);

Route::middleware('web')->group(function () {
    Route::post('rfqs', [RfqController::class, 'store'])->middleware('throttle:rfq-submissions');

    Route::get('auth/csrf', function (Request $request) {
        return response()
            ->json(['csrf_token' => $request->session()->token()])
            ->header('Cache-Control', 'no-store');
    });

    Route::post('auth/challenge', [AuthController::class, 'challenge'])
        ->middleware('throttle:30,1,operation-portal-challenge');

    Route::middleware('throttle:10,1,operation-portal-login')->group(function () {
        Route::post('admin/login', [AuthController::class, 'AdminLogin']);
        Route::post('operations/login', [AuthController::class, 'OperationLogin']);
    });

    Route::middleware(AuthenticateOperatingPortalCookie::class)->group(function () {
        Route::controller(DailySiteReportController::class)->prefix('operations/site-reports')->scopeBindings()
            ->middleware(['cache.headers:private;no_store', 'can:list-site-reports'])->group(function (): void {
                Route::get('/', 'index');
                Route::post('/', 'store')->can('create-site-reports');
                Route::get('{report}', 'show')->can('view-site-report', 'report');
                Route::get('{report}/assignment-projects', 'assignmentProjects')->can('manage-site-reports');
                Route::get('{report}/assignment-options', 'assignmentOptions')->can('manage-site-reports');
                Route::patch('{report}', 'update')->can('edit-site-report', 'report');
                Route::delete('{report}', 'destroy')->can('write-site-report', 'report');
                Route::post('{report}/files', 'upload')->can('edit-site-report', 'report');
                Route::get('{report}/files/{file}', 'file')->can('view-site-report', 'report')->name('site-reports.files.view');
                Route::delete('{report}/files/{file}', 'remove')->can('edit-site-report', 'report');
                Route::post('{report}/submit', 'submit')->can('write-site-report', 'report');
                Route::post('{report}/approve', 'approve')->can('approve-site-reports');
                Route::get('{report}/pdf', 'pdf')->can('view-site-report', 'report')->name('site-reports.pdf');
            });

        Route::controller(RfqController::class)->prefix('operations/rfqs')->scopeBindings()
            ->middleware(['cache.headers:private;no_store', 'can:view-rfq-inbox'])->group(function (): void {
                Route::get('/', 'index');
                Route::get('{rfq}', 'show')->whereNumber('rfq');
                Route::patch('{rfq}', 'review')->whereNumber('rfq');
                Route::get('{rfq}/attachments/{attachment}', 'download')
                    ->whereNumber(['rfq', 'attachment'])->name('rfqs.attachments.download');
            });

        Route::controller(RfqServiceController::class)->prefix('operations/settings/rfq-services')
            ->middleware(['cache.headers:private;no_store', 'can:edit-rfq-services'])->group(function (): void {
                Route::get('/', 'index');
                Route::post('/', 'store');
                Route::patch('{service}', 'update');
            });

        Route::controller(ProjectController::class)->prefix('operations/projects')
            ->middleware(['cache.headers:private;no_store', 'can:view-internal-projects'])->group(function (): void {
                Route::get('/', 'index');
                Route::get('{project}', 'show')->whereNumber('project');
                Route::post('/', 'store')->can('manage-project');
                Route::patch('{project}', 'update')->whereNumber('project')->can('manage-project');
                Route::post('{project}/finish', 'finish')->whereNumber('project')->can('manage-project');
                Route::get('{project}/publish', 'publication')->whereNumber('project')->can('publish-project');
                Route::post('{project}/publish', 'publish')->whereNumber('project')->can('publish-project');
                Route::get('assignments', [ProjectAssignmentController::class, 'index']);
                Route::controller(ProjectAssignmentController::class)->middleware('can:manage-project-assignments')->group(function (): void {
                    Route::get('assignment-projects', 'projectOptions');
                    Route::patch('assignments/{assignment}', 'update')->whereNumber('assignment');
                    Route::delete('assignments/{assignment}', 'removeAssignment')->whereNumber('assignment');
                    Route::get('available-staff', 'available');
                    Route::get('{project}/available-staff', 'available')->whereNumber('project');
                    Route::post('{project}/assignments', 'store')->whereNumber('project');
                    Route::delete('{project}/assignments/{staff}', 'destroy')->whereNumber(['project', 'staff']);
                });
            });

        Route::controller(StaffController::class)->scopeBindings()->middleware('cache.headers:private;no_store')->group(function () {
            Route::get('profile', 'profile');
            Route::get('staff', 'index')->can('manage-staff-directory');
            Route::post('staff', 'addStaffMember')->can('manage-staff-directory');
            Route::get('staff/{staff}', 'show')->can('view-staff', 'staff');
            Route::patch('staff/{staff}', 'update')->can('manage-staff', 'staff');
            Route::delete('staff/{staff}', 'destroy')->can('manage-staff', 'staff');
            Route::post('staff/{staff}/documents', 'saveDocument')->can('manage-staff', 'staff');
            Route::patch('staff/{staff}/documents/{document}', 'saveDocument')->can('manage-staff', 'staff');
            Route::delete('staff/{staff}/documents/{document}', 'deleteDocument')->can('manage-staff', 'staff');
            Route::get('staff/{staff}/documents/{document}/file', 'viewDocument')
                ->can('view-staff', 'staff')->name('staff.documents.view');
        });

        Route::get('user', function (Request $request) {
            return response()
                ->json([
                    ...$request->user()->only(['id', 'name', 'user_name', 'role', 'status']),
                    'can_edit_rfq_services' => $request->user()->can('edit-rfq-services'),
                ])
                ->header('Cache-Control', 'no-store');
        });

        Route::post('logout', [AuthController::class, 'logout'])
            ->name('msm.logout');
    });
});
