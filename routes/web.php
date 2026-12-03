<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdministrationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CoachWorkspaceController;
use App\Http\Controllers\TeamSetupController;
use App\Http\Controllers\UserImportController;
use App\Http\Middleware\ActiveAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');
Route::get('/thanks', fn () => view('thanks', ['content' => DB::table('site_content')->find(1)]))->name('thanks');

Route::middleware('guest')->group(function () {
    Route::view('/login', 'auth.login')->name('login');
    Route::post('/login', [AccountController::class, 'login'])->middleware('throttle:orange-login');
    Route::view('/account/link', 'auth.link')->name('password.request');
    Route::post('/account/link', [AccountController::class, 'sendLink'])->middleware('throttle:orange-link')->name('password.email');
    Route::get('/account/reset/{token}', fn (string $token) => view('auth.reset', ['token' => $token]))->name('password.reset');
    Route::post('/account/reset', [AccountController::class, 'reset'])->middleware('throttle:orange-reset')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AccountController::class, 'logout'])->name('logout');
    Route::middleware(ActiveAccount::class)->group(function () {
        Route::post('/admin/import/preview', [UserImportController::class, 'preview'])->name('admin.import.preview');
        Route::get('/admin/import/preview', [UserImportController::class, 'showPreview'])->name('admin.import.show');
        Route::post('/admin/import/commit', [UserImportController::class, 'commit'])->name('admin.import.commit');
        Route::get('/coach', [CoachWorkspaceController::class, 'index'])->name('coach.workspace');
        Route::post('/coach/students', [CoachWorkspaceController::class, 'addStudent'])->name('coach.students');
        Route::post('/coach/projects', [CoachWorkspaceController::class, 'addProject'])->name('coach.projects');
        Route::post('/coach/students/{student}/advice', [CoachWorkspaceController::class, 'advise'])->whereNumber('student')->middleware('throttle:20,1,coach-advice')->name('coach.advise');
        Route::get('/coach-advice', [CoachWorkspaceController::class, 'inbox'])->name('coach.advice');
        Route::get('/teams/setup', [TeamSetupController::class, 'index'])->name('teams.setup');
        Route::post('/teams/setup', [TeamSetupController::class, 'store'])->name('teams.setup.store');
        Route::delete('/teams/setup/{team}', [TeamSetupController::class, 'destroy'])->whereNumber('team')->name('teams.setup.destroy');
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/progress', [DashboardController::class, 'status'])->middleware('throttle:30,1,orange-progress')->name('progress');
        Route::post('/evaluations/{assignment}', [DashboardController::class, 'feedback'])->whereNumber('assignment')->middleware('throttle:30,1,orange-feedback')->name('feedback.submit');
        Route::get('/appreciation', [DashboardController::class, 'appreciation'])->name('appreciation');
        Route::post('/appreciation', [DashboardController::class, 'sendAppreciation'])->middleware('throttle:12,1,orange-appreciation')->name('appreciation.send');
        Route::get('/reports', [DashboardController::class, 'reports'])->name('reports');
        Route::get('/reports/{student}', [DashboardController::class, 'report'])->whereNumber('student')->name('reports.show');

        Route::prefix('admin')->middleware('can:administration')->group(function () {
            Route::get('/', [AdministrationController::class, 'index'])->name('admin');
            Route::post('/round/open', [AdministrationController::class, 'open'])->name('admin.open');
            Route::post('/round/timer', [AdministrationController::class, 'timer'])->name('admin.timer');
            Route::post('/round/release', [AdministrationController::class, 'releaseEarly'])->name('admin.release');
            Route::post('/projects', [AdministrationController::class, 'project'])->name('admin.projects');
            Route::post('/teams', [AdministrationController::class, 'team'])->name('admin.teams');
            Route::post('/members', [AdministrationController::class, 'member'])->name('admin.members');
            Route::delete('/members/{member}', [AdministrationController::class, 'removeMember'])->whereNumber('member')->name('admin.members.remove');
            Route::post('/moderation/{feedback}', [AdministrationController::class, 'review'])->whereNumber('feedback')->name('admin.review');
            Route::post('/retry/{student}', [AdministrationController::class, 'retry'])->whereNumber('student')->name('admin.retry');

            Route::middleware('can:super-admin')->group(function () {
                Route::post('/demo/reports', [AdministrationController::class, 'requestDemoReports'])->name('admin.demo.reports');
                Route::post('/accounts', [AdministrationController::class, 'account'])->name('admin.accounts');
                Route::post('/accounts/invite', [AdministrationController::class, 'inviteAccounts'])->middleware('throttle:1,1,orange-invitations')->name('admin.accounts.invite');
                Route::post('/accounts/{account}/status', [AdministrationController::class, 'accountStatus'])->whereNumber('account')->name('admin.accounts.status');
                Route::post('/reviewer/{feedback}', [AdministrationController::class, 'reviewer'])->whereNumber('feedback')->name('admin.reviewer');
                Route::post('/content', [AdministrationController::class, 'content'])->name('admin.content');
            });
        });
    });
});

