<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\StaffController;
use App\Http\Middleware\AuthenticateOperatingPortalCookie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->group(function () {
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
                ->json($request->user()->only([
                    'id', 'name', 'user_name', 'role', 'status',
                ]))
                ->header('Cache-Control', 'no-store');
        });

        Route::post('logout', [AuthController::class, 'logout'])
            ->name('msm.logout');
    });
});
