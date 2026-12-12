<?php

use App\Http\Controllers\Web\OfflineWorkspaceController;
use App\Http\Middleware\EnsureOfflineCitizen;
use Illuminate\Support\Facades\Route;

Route::prefix('reports/offline-api')->name('reports.offline-api.')->group(function (): void {
    Route::get('/context', [OfflineWorkspaceController::class, 'context'])
        ->middleware('throttle:60,1')->name('context');

    Route::middleware([EnsureOfflineCitizen::class, 'throttle:60,1'])->group(function (): void {
        Route::post('/drafts/sync', [OfflineWorkspaceController::class, 'sync'])
            ->defaults('offline_action', 'sync')->name('sync');
        Route::get('/drafts/{clientUuid}', [OfflineWorkspaceController::class, 'show'])
            ->whereUuid('clientUuid')->defaults('offline_action', 'show')->name('show');
        Route::post('/drafts/{clientUuid}/attachments/{attachmentId}', [OfflineWorkspaceController::class, 'attachment'])
            ->whereUuid('clientUuid')->whereUuid('attachmentId')->middleware('throttle:20,1')
            ->defaults('offline_action', 'attachment')->name('attachment');
        Route::post('/drafts/{clientUuid}/submit', [OfflineWorkspaceController::class, 'submit'])
            ->whereUuid('clientUuid')->middleware('throttle:10,1')
            ->defaults('offline_action', 'submit')->name('submit');
    });
});
