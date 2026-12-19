<?php

use App\Http\Controllers\Admin\ArticleCategoryController;
use App\Http\Controllers\Admin\ContributorApprovalController;
use App\Http\Controllers\Admin\LegalArticleAdminController;
use App\Http\Controllers\Admin\TopicController;
use App\Http\Controllers\LegalAwareness\ArticleNotificationController;
use App\Http\Controllers\LegalAwareness\ContributorArticleController;
use App\Http\Controllers\LegalAwareness\PublicLegalArticleController;
use App\Http\Controllers\LegalAwareness\TopicSubscriptionController;
use Illuminate\Support\Facades\Route;

Route::get('/know-your-rights', [PublicLegalArticleController::class, 'index'])->name('legal.public.index');
Route::get('/know-your-rights/topics', [TopicSubscriptionController::class, 'index'])->name('legal.topics.index');
Route::get('/know-your-rights/{slug}', [PublicLegalArticleController::class, 'show'])
    ->where('slug', '[^/]{1,190}')
    ->name('legal.public.show');

Route::middleware('auth')
    ->prefix('contributor/articles')
    ->name('legal.contributor.articles.')
    ->group(function (): void {
        Route::get('/', [ContributorArticleController::class, 'index'])->name('index');
        Route::get('/create', [ContributorArticleController::class, 'create'])->name('create');
        Route::post('/', [ContributorArticleController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::get('/{article}/edit', [ContributorArticleController::class, 'edit'])->whereNumber('article')->name('edit');
        Route::put('/{article}', [ContributorArticleController::class, 'update'])->whereNumber('article')->middleware('throttle:20,1')->name('update');
        Route::get('/{article}/preview', [ContributorArticleController::class, 'preview'])->whereNumber('article')->name('preview');
        foreach (['publish', 'unpublish', 'archive'] as $action) {
            Route::post('/{article}/'.$action, [ContributorArticleController::class, $action])
                ->whereNumber('article')->middleware('throttle:20,1')->name($action);
        }
    });

Route::middleware('auth')->group(function (): void {
    Route::post('/topics/{topic}/follow', [TopicSubscriptionController::class, 'follow'])
        ->whereNumber('topic')->middleware('throttle:30,1')->name('legal.topics.follow');
    Route::delete('/topics/{topic}/follow', [TopicSubscriptionController::class, 'unfollow'])
        ->whereNumber('topic')->middleware('throttle:30,1')->name('legal.topics.unfollow');
    Route::get('/my-followed-topics', [TopicSubscriptionController::class, 'followed'])
        ->name('legal.followed-topics.index');

    Route::get('/my-notifications', [ArticleNotificationController::class, 'index'])
        ->name('legal.notifications.index');
    Route::get('/my-notifications/{notification}/open', [ArticleNotificationController::class, 'open'])
        ->whereUuid('notification')->name('legal.notifications.open');
    Route::post('/my-notifications/{notification}/read', [ArticleNotificationController::class, 'markAsRead'])
        ->whereUuid('notification')->name('legal.notifications.read');
});

Route::middleware(['auth', 'admin'])
    ->prefix('admin/legal-awareness')
    ->name('admin.legal-awareness.')
    ->group(function (): void {
        Route::get('/articles', [LegalArticleAdminController::class, 'index'])->name('articles.index');

        Route::get('/contributors', [ContributorApprovalController::class, 'index'])->name('contributors.index');
        Route::post('/contributors/{user}/approve', [ContributorApprovalController::class, 'approve'])
            ->whereNumber('user')->middleware('throttle:20,1')->name('contributors.approve');
        Route::post('/contributors/{user}/revoke', [ContributorApprovalController::class, 'revoke'])
            ->whereNumber('user')->middleware('throttle:20,1')->name('contributors.revoke');

        Route::get('/categories', [ArticleCategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [ArticleCategoryController::class, 'store'])->middleware('throttle:20,1')->name('categories.store');
        Route::put('/categories/{category}', [ArticleCategoryController::class, 'update'])->whereNumber('category')
            ->middleware('throttle:20,1')->name('categories.update');
        Route::delete('/categories/{category}', [ArticleCategoryController::class, 'destroy'])->whereNumber('category')
            ->middleware('throttle:20,1')->name('categories.destroy');

        Route::get('/topics', [TopicController::class, 'index'])->name('topics.index');
        Route::post('/topics', [TopicController::class, 'store'])->middleware('throttle:20,1')->name('topics.store');
        Route::put('/topics/{topic}', [TopicController::class, 'update'])->whereNumber('topic')
            ->middleware('throttle:20,1')->name('topics.update');
        Route::delete('/topics/{topic}', [TopicController::class, 'destroy'])->whereNumber('topic')
            ->middleware('throttle:20,1')->name('topics.destroy');
    });
