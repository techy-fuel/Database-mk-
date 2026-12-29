<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OrganisationController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserController;
use App\Support\Permissions;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');
Route::post('/locale', [AccountController::class, 'locale'])->name('locale');

Route::middleware('auth')->group(function () {
    // Reachable before the account is secured, because this is where it gets secured.
    Route::get('/account', [AccountController::class, 'show'])->name('account.show');
    Route::put('/account', [AccountController::class, 'update'])->name('account.update');
    Route::delete('/account/sessions', [AccountController::class, 'endOtherSessions'])->name('account.sessions');

    Route::middleware('secured')->group(function () {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');

        Route::middleware('permission:'.Permissions::ORGANISATION_VIEW)->group(function () {
            Route::get('/organisation', [OrganisationController::class, 'index'])->name('organisation.index');
            Route::get('/organisation/departments/{department}', [OrganisationController::class, 'department'])->name('organisation.department');
        });

        Route::get('/users', [UserController::class, 'index'])->middleware('permission:'.Permissions::USERS_VIEW)->name('users.index');
        Route::middleware('permission:'.Permissions::USERS_MANAGE)->group(function () {
            Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
            Route::post('/users', [UserController::class, 'store'])->name('users.store');
            Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
            Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::delete('/users/{user}/two-factor', [UserController::class, 'resetTwoFactor'])->name('users.two-factor');
        });

        Route::middleware('permission:'.Permissions::ROLES_MANAGE)->group(function () {
            Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
            Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
            Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        });

        Route::middleware('permission:'.Permissions::AUDIT_VIEW)->group(function () {
            Route::get('/activity/audit', [ActivityController::class, 'audit'])->name('activity.audit');
            Route::get('/activity/sign-ins', [ActivityController::class, 'signIns'])->name('activity.sign-ins');
        });
    });
});
