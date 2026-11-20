<?php

use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

// Language switch: works for guests (login page, stored in session) and users (saved on the user).
Route::post('locale/{locale}', LocaleController::class)
    ->whereIn('locale', ['bn', 'en'])
    ->name('locale.update');

Route::middleware(['auth'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    // Owner only
    Route::middleware('can:manage-users')->group(function () {
        Route::livewire('users', 'pages::users.index')->name('users.index');
        Route::livewire('users/create', 'pages::users.form')->name('users.create');
        Route::livewire('users/{user}/edit', 'pages::users.form')->name('users.edit');
    });
});

require __DIR__.'/settings.php';
