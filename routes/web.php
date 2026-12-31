<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AlumniController;
use App\Http\Controllers\AssociationController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\ConsentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DuplicateController;
use App\Http\Controllers\EmploymentController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\GraduationController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\MessagingSettingsController;
use App\Http\Controllers\OptOutController;
use App\Http\Controllers\OrganisationController;
use App\Http\Controllers\PeopleExportController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SavedFilterController;
use App\Http\Controllers\SegmentController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\UnsubscribeController;
use App\Http\Controllers\UserController;
use App\Support\Permissions;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');
Route::post('/locale', [AccountController::class, 'locale'])->name('locale');

Route::middleware(['signed', 'throttle:30,1'])->whereNumber('recipient')->group(function () {
    Route::get('/unsubscribe/{recipient}', [UnsubscribeController::class, 'show'])->name('unsubscribe');
    Route::post('/unsubscribe/{recipient}', [UnsubscribeController::class, 'store']);
});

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

        Route::middleware('permission:'.Permissions::ORGANISATION_MANAGE)->group(function () {
            Route::get('/setup/{type}', [SetupController::class, 'index'])->name('setup.index');
            Route::post('/setup/{type}', [SetupController::class, 'store'])->name('setup.store');
            Route::put('/setup/{type}/{id}', [SetupController::class, 'update'])->whereNumber('id')->name('setup.update');
        });

        Route::middleware('permission:'.Permissions::PEOPLE_VIEW)->whereNumber(['person', 'student', 'record', 'filter'])->group(function () {
            Route::get('/people', [PersonController::class, 'index'])->name('people.index');
            Route::get('/alumni', [AlumniController::class, 'index'])->name('alumni.index');
            Route::get('/people/{person}', [PersonController::class, 'show'])->name('people.show');
            Route::get('/people/{person}/photo', [PhotoController::class, 'show'])->name('people.photo');
            Route::post('/saved-filters', [SavedFilterController::class, 'store'])->name('filters.store');
            Route::delete('/saved-filters/{filter}', [SavedFilterController::class, 'destroy'])->name('filters.destroy');

            Route::middleware('permission:'.Permissions::PEOPLE_MANAGE)->group(function () {
                Route::get('/people/create', [PersonController::class, 'create'])->name('people.create');
                Route::post('/people', [PersonController::class, 'store'])->name('people.store');
                Route::get('/people/{person}/edit', [PersonController::class, 'edit'])->name('people.edit');
                Route::put('/people/{person}', [PersonController::class, 'update'])->name('people.update');
                Route::post('/people/{person}/photo', [PhotoController::class, 'store'])->name('people.photo.store');
                Route::delete('/people/{person}/photo', [PhotoController::class, 'destroy'])->name('people.photo.destroy');
                Route::post('/people/{person}/students', [StudentController::class, 'store'])->name('students.store');
                Route::put('/people/{person}/students/{student}', [StudentController::class, 'update'])->name('students.update');
                Route::post('/people/{person}/students/{student}/move', [StudentController::class, 'move'])->name('students.move');
                Route::put('/people/{person}/students/{student}/status', [StudentController::class, 'status'])->name('students.status');
                Route::post('/people/{person}/employment', [EmploymentController::class, 'store'])->name('employment.store');
                Route::put('/people/{person}/employment/{record}', [EmploymentController::class, 'update'])->name('employment.update');
                Route::post('/people/{person}/associations', [AssociationController::class, 'store'])->name('associations.store');
                Route::put('/people/{person}/associations/{record}', [AssociationController::class, 'update'])->name('associations.update');
                Route::post('/people/{person}/consents', [ConsentController::class, 'store'])->name('consents.store');
                Route::post('/people/{person}/graduations', [GraduationController::class, 'store'])->name('graduations.store');
                Route::put('/people/{person}/graduations/{record}', [GraduationController::class, 'update'])->name('graduations.update');
                Route::delete('/people/{person}/graduations/{record}', [GraduationController::class, 'destroy'])->name('graduations.destroy');
                Route::put('/people/{person}/alumni', [AlumniController::class, 'update'])->name('alumni.update');
                Route::post('/people/{person}/engagements', [AlumniController::class, 'engage'])->name('engagements.store');
                Route::delete('/people/{person}/engagements/{record}', [AlumniController::class, 'forget'])->name('engagements.destroy');
            });

            Route::middleware('permission:'.Permissions::PEOPLE_ARCHIVE)->group(function () {
                Route::delete('/people/{person}', [PersonController::class, 'archive'])->name('people.archive');
                Route::put('/people/{person}/restore', [PersonController::class, 'restore'])->name('people.restore');
            });
        });

        Route::middleware(['permission:'.Permissions::PEOPLE_VIEW, 'permission:'.Permissions::PEOPLE_EXPORT])
            ->get('/people/export', PeopleExportController::class)->name('people.export');

        Route::middleware(['permission:'.Permissions::PEOPLE_VIEW, 'permission:'.Permissions::IMPORTS_CREATE])->whereNumber(['batch', 'row'])->group(function () {
            Route::get('/imports', [ImportController::class, 'index'])->name('imports.index');
            Route::post('/imports', [ImportController::class, 'store'])->name('imports.store');
            Route::get('/imports/{batch}', [ImportController::class, 'show'])->name('imports.show');
            Route::post('/imports/{batch}/check', [ImportController::class, 'check'])->name('imports.check');
            Route::put('/imports/{batch}/rows/{row}', [ImportController::class, 'correct'])->name('imports.correct');
            Route::put('/imports/{batch}/rows/{row}/decision', [ImportController::class, 'decide'])->name('imports.decide');
            Route::post('/imports/{batch}/submit', [ImportController::class, 'submit'])->name('imports.submit');
            Route::get('/imports/{batch}/report', [ImportController::class, 'report'])->name('imports.report');
            Route::delete('/imports/{batch}', [ImportController::class, 'discard'])->name('imports.discard');
            Route::post('/imports/{batch}/approve', [ImportController::class, 'approve'])
                ->middleware('permission:'.Permissions::IMPORTS_APPROVE)->name('imports.approve');
        });

        Route::middleware(['permission:'.Permissions::PEOPLE_VIEW, 'permission:'.Permissions::PEOPLE_MERGE])->whereNumber(['candidate', 'merge'])->group(function () {
            Route::get('/duplicates', [DuplicateController::class, 'index'])->name('duplicates.index');
            Route::post('/duplicates/scan', [DuplicateController::class, 'scan'])->name('duplicates.scan');
            Route::post('/duplicates/{candidate}/merge', [DuplicateController::class, 'merge'])->name('duplicates.merge');
            Route::post('/duplicates/{candidate}/dismiss', [DuplicateController::class, 'dismiss'])->name('duplicates.dismiss');
            Route::post('/merges/{merge}/undo', [DuplicateController::class, 'undo'])->name('merges.undo');
        });

        Route::middleware('permission:'.Permissions::EVENTS_VIEW)->whereNumber(['event', 'registration'])->group(function () {
            Route::get('/events', [EventController::class, 'index'])->name('events.index');
            Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
            Route::middleware('permission:'.Permissions::EVENTS_MANAGE)->group(function () {
                Route::post('/events', [EventController::class, 'store'])->name('events.store');
                Route::put('/events/{event}', [EventController::class, 'update'])->name('events.update');
                Route::middleware('permission:'.Permissions::PEOPLE_VIEW)->group(function () {
                    Route::post('/events/{event}/registrations', [EventController::class, 'register'])->name('events.register');
                    Route::put('/events/{event}/registrations/{registration}', [EventController::class, 'attendance'])->name('events.attendance');
                    Route::delete('/events/{event}/registrations/{registration}', [EventController::class, 'unregister'])->name('events.unregister');
                });
            });
        });

        Route::middleware('permission:'.Permissions::CAMPAIGNS_MANAGE)->prefix('messaging')->whereNumber(['campaign', 'segment', 'template', 'entry'])->group(function () {
            Route::get('/campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
            Route::post('/campaigns', [CampaignController::class, 'store'])->name('campaigns.store');
            Route::get('/campaigns/{campaign}', [CampaignController::class, 'show'])->name('campaigns.show');
            Route::put('/campaigns/{campaign}', [CampaignController::class, 'update'])->name('campaigns.update');
            Route::delete('/campaigns/{campaign}', [CampaignController::class, 'destroy'])->name('campaigns.destroy');
            Route::post('/campaigns/{campaign}/submit', [CampaignController::class, 'submit'])->name('campaigns.submit');
            Route::post('/campaigns/{campaign}/cancel', [CampaignController::class, 'cancel'])->name('campaigns.cancel');
            Route::get('/audiences', [SegmentController::class, 'index'])->name('segments.index');
            Route::post('/audiences', [SegmentController::class, 'store'])->name('segments.store');
            Route::put('/audiences/{segment}', [SegmentController::class, 'update'])->name('segments.update');
            Route::get('/templates', [TemplateController::class, 'index'])->name('templates.index');
            Route::post('/templates', [TemplateController::class, 'store'])->name('templates.store');
            Route::put('/templates/{template}', [TemplateController::class, 'update'])->name('templates.update');

            Route::middleware('permission:'.Permissions::CAMPAIGNS_APPROVE)->group(function () {
                Route::post('/campaigns/{campaign}/approve', [CampaignController::class, 'approve'])->name('campaigns.approve');
                Route::post('/campaigns/{campaign}/return', [CampaignController::class, 'reject'])->name('campaigns.return');
                Route::post('/campaigns/{campaign}/resume', [CampaignController::class, 'resume'])->name('campaigns.resume');
                Route::post('/campaigns/{campaign}/retry', [CampaignController::class, 'retry'])->name('campaigns.retry');
                Route::post('/audiences/{segment}/approve', [SegmentController::class, 'approve'])->middleware('permission:'.Permissions::PEOPLE_VIEW)->name('segments.approve');
                Route::post('/templates/{template}/provider', [TemplateController::class, 'provider'])->name('templates.provider');
                Route::get('/opt-outs', [OptOutController::class, 'index'])->name('optouts.index');
                Route::post('/opt-outs', [OptOutController::class, 'store'])->name('optouts.store');
                Route::delete('/opt-outs/{entry}', [OptOutController::class, 'destroy'])->name('optouts.destroy');
                Route::get('/settings', [MessagingSettingsController::class, 'show'])->name('messaging.settings');
                Route::post('/settings/{channel}/check', [MessagingSettingsController::class, 'check'])->whereIn('channel', ['whatsapp', 'email'])->middleware('throttle:10,1')->name('messaging.check');
            });
        });

        Route::middleware(['permission:'.Permissions::PEOPLE_VIEW, 'permission:'.Permissions::REPORTS_VIEW])->group(function () {
            Route::get('/reports/people', [ReportController::class, 'people'])->name('reports.people');
            Route::get('/reports/people/export', [ReportController::class, 'exportPeople'])->name('reports.people.export');
        });
        Route::middleware('permission:'.Permissions::CAMPAIGNS_MANAGE)->group(function () {
            Route::get('/reports/campaigns', [ReportController::class, 'campaigns'])->name('reports.campaigns');
            Route::get('/reports/campaigns/export', [ReportController::class, 'exportCampaigns'])->name('reports.campaigns.export');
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
