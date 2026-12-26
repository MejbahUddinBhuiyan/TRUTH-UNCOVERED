<?php

use App\Enums\ReportStatus;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EvidenceReviewController;
use App\Http\Controllers\Admin\PublicationReviewController;
use App\Http\Controllers\Admin\ReportLifecycleController;
use App\Http\Controllers\Admin\ReportReviewController;
use App\Http\Controllers\Auth\CitizenAuthController;
use App\Http\Controllers\Web\LanguageController;
use App\Http\Controllers\Web\PublicReportPageController;
use App\Models\Report;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Home Page
|--------------------------------------------------------------------------
*/

Route::view('/', 'home')->name('home');
Route::view('/analytics', 'analytics.index')->name('analytics.index');

/*
|--------------------------------------------------------------------------
| Guest Authentication Routes
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {
    Route::get(
        '/register',
        [CitizenAuthController::class, 'showRegister']
    )->name('register');

    Route::post(
        '/register',
        [CitizenAuthController::class, 'register']
    )->middleware('throttle:5,1');

    Route::get(
        '/login',
        [CitizenAuthController::class, 'showLogin']
    )->name('login');

    Route::post(
        '/login',
        [CitizenAuthController::class, 'login']
    )->middleware('throttle:10,1');
});

/*
|--------------------------------------------------------------------------
| Authenticated User Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {

    // Citizen Dashboard.
    // Administrators are redirected to their admin workspace.
    Route::get('/dashboard', function () {
        if (auth()->user()->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        return view('dashboard', [
            'recentCases' => Report::query()->forUser(auth()->user())
                ->where('status', '!=', ReportStatus::Draft->value)
                ->withMax('followUps', 'submitted_at')
                ->latest('updated_at')->latest('id')->limit(5)->get(),
        ]);
    })->name('dashboard');

    // Logout for citizens and administrators.
    Route::post(
        '/logout',
        [CitizenAuthController::class, 'logout']
    )->name('logout');
});

/*
|--------------------------------------------------------------------------
| Public Verified Report Directory
|--------------------------------------------------------------------------
*/

Route::get(
    '/public-reports/{reference}',
    [PublicReportPageController::class, 'show']
)
    ->where('reference', '[A-Za-z0-9-]+')
    ->name('public-reports.show');

Route::get(
    '/public-reports',
    [PublicReportPageController::class, 'index']
)->name('public-reports.index');

/*
|--------------------------------------------------------------------------
| English / Bangla Language Switching
|--------------------------------------------------------------------------
*/

Route::post(
    '/language',
    [LanguageController::class, 'update']
)
    ->middleware('throttle:20,1')
    ->name('language.update');

/*
|--------------------------------------------------------------------------
| Central Admin Panel
|--------------------------------------------------------------------------
|
| Only authenticated administrators can access these routes.
|
| Features:
| - Admin Dashboard
| - Report Verification Queue
| - Admin Report Details
|
*/

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'admin'])
    ->group(function () {

        // Admin Dashboard.
        Route::get(
            '/dashboard',
            [DashboardController::class, 'index']
        )->name('dashboard');

        Route::get('/audit', [AuditLogController::class, 'index'])->name('audit.index');

        Route::get('/evidence', [EvidenceReviewController::class, 'index'])
            ->name('evidence.index');

        Route::get('/evidence/{report}', [EvidenceReviewController::class, 'show'])
            ->whereUuid('report')
            ->name('evidence.show');

        Route::get('/publication', [PublicationReviewController::class, 'index'])
            ->name('publication.index');
        Route::get('/publication/{report}', [PublicationReviewController::class, 'show'])
            ->whereUuid('report')
            ->name('publication.show');
        Route::post('/publication/{report}', [PublicationReviewController::class, 'update'])
            ->whereUuid('report')
            ->middleware('throttle:20,1')
            ->name('publication.update');

        // Report Verification Queue.
        Route::get(
            '/reports',
            [ReportReviewController::class, 'index']
        )->name('reports.index');

        // Individual Report Details.
        Route::get(
            '/reports/{report}',
            [ReportReviewController::class, 'show']
        )
            ->whereUuid('report')
            ->name('reports.show');

        // Submit an administrator verification decision.
        Route::post(
            '/reports/{report}/status',
            [ReportReviewController::class, 'updateStatus']
        )
            ->whereUuid('report')
            ->middleware('throttle:10,1')
            ->name('reports.status');

        // Later case progress uses its own workflow and mandatory form revision.
        Route::get('/reports/{report}/tracking', [ReportReviewController::class, 'tracking'])
            ->whereUuid('report')->name('reports.tracking');
        Route::post('/reports/{report}/case-stage', [ReportLifecycleController::class, 'updateCase'])
            ->whereUuid('report')->middleware('throttle:10,1')->name('reports.case-stage');

        Route::post('/reports/{report}/lifecycle', [ReportLifecycleController::class, 'update'])
            ->whereUuid('report')
            ->middleware('throttle:10,1')
            ->name('reports.lifecycle');

    });

/*
|--------------------------------------------------------------------------
| Existing Group Modules
|--------------------------------------------------------------------------
|
| Preserve all four merged project features.
|
*/

// Community Trust Score module (Module 3, Member-3).
require __DIR__.'/trust_web.php';

// Citizen Report Making module (Module 1, Member-4).
require __DIR__.'/report_web.php';

// Encrypted Evidence Vault module (Member-2).
require __DIR__.'/evidence_web.php';

// Anonymous Reporting and Verified Citizen Badge (Member-3).
require __DIR__.'/verification_web.php';

// Fraud and Spam Moderation (Module 2, Feature 4, Member-4).
require __DIR__.'/moderation_web.php';

// Multi-Admin Verification, Organization Assignment and Brevo Email.
require __DIR__.'/multi_admin_web.php';

// Impact Stories and Documented Outcomes.
require __DIR__.'/impact_stories_web.php';

// Legal Awareness articles, contributor approvals, categories and topics.
require __DIR__.'/legal_awareness_web.php';

require __DIR__.'/heatmap_web.php';
require __DIR__.'/civic_rewards_web.php';
