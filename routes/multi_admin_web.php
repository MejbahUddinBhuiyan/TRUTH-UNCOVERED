<?php

/*
|--------------------------------------------------------------------------
| Multi-Admin Report Verification, Organization Assignment and Brevo Email
|--------------------------------------------------------------------------
| Loaded from routes/web.php.
*/

use App\Http\Controllers\Admin\EmailNotificationController;
use App\Http\Controllers\Admin\OrganizationController;
use App\Http\Controllers\Admin\ReportWorkflowController;
use App\Http\Controllers\Web\EvidenceRequestResponseController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::get('/organizations', [OrganizationController::class, 'index'])->name('organizations.index');
        Route::get('/organizations/create', [OrganizationController::class, 'create'])->name('organizations.create');
        Route::post('/organizations', [OrganizationController::class, 'store'])->middleware('throttle:20,1')->name('organizations.store');
        Route::get('/organizations/{organization}/edit', [OrganizationController::class, 'edit'])->whereUuid('organization')->name('organizations.edit');
        Route::put('/organizations/{organization}', [OrganizationController::class, 'update'])->whereUuid('organization')->middleware('throttle:20,1')->name('organizations.update');
        Route::post('/organizations/{organization}/status', [OrganizationController::class, 'status'])->whereUuid('organization')->middleware('throttle:20,1')->name('organizations.status');

        Route::get('/email-notifications', [EmailNotificationController::class, 'index'])->name('email-notifications.index');

        Route::prefix('/reports/{report}')->whereUuid('report')->middleware('throttle:20,1')->group(function (): void {
            Route::post('/evidence-requests', [ReportWorkflowController::class, 'storeEvidenceRequest'])->name('reports.evidence-requests.store');
            Route::post('/evidence-requests/{evidenceRequest}/cancel', [ReportWorkflowController::class, 'cancelEvidenceRequest'])
                ->whereUuid('evidenceRequest')->name('reports.evidence-requests.cancel');
            Route::post('/assignments', [ReportWorkflowController::class, 'assign'])->name('reports.assignments.store');
            Route::post('/assignments/{assignment}/reassign', [ReportWorkflowController::class, 'reassign'])->whereUuid('assignment')->name('reports.assignments.reassign');
            Route::post('/assignments/{assignment}/cancel', [ReportWorkflowController::class, 'cancelAssignment'])->whereUuid('assignment')->name('reports.assignments.cancel');
            Route::post('/assignments/{assignment}/progress', [ReportWorkflowController::class, 'progress'])->whereUuid('assignment')->name('reports.assignments.progress');
        });
    });

Route::middleware('auth')
    ->post('/reports/{report}/evidence-requests/{evidenceRequest}/respond', [EvidenceRequestResponseController::class, 'respond'])
    ->whereUuid('report')->whereUuid('evidenceRequest')
    ->middleware('throttle:10,1')
    ->name('reports.evidence-requests.respond');
