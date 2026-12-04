<?php

use App\Http\Controllers\Auth\CitizenAuthController;
use App\Http\Controllers\Web\LanguageController;
use App\Http\Controllers\Web\PublicReportPageController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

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

Route::middleware('auth')->group(function () {
    Route::view('/dashboard', 'dashboard')
        ->name('dashboard');

    Route::post(
        '/logout',
        [CitizenAuthController::class, 'logout']
    )->name('logout');
});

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

Route::post(
    '/language',
    [LanguageController::class, 'update']
)
    ->middleware('throttle:20,1')
    ->name('language.update');

// Community Trust Score module (Module 3, Member-3).
require __DIR__.'/trust_web.php';

// Citizen Report Making module (Module 1, Member-4).
require __DIR__.'/report_web.php';

// Encrypted Evidence Vault module (Member-2).
require __DIR__.'/evidence_web.php';
