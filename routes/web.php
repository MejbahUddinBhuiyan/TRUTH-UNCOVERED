
<?php

use App\Http\Controllers\Auth\CitizenAuthController;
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
