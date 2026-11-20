<?php

use App\Http\Controllers\BookingPhotoController;
use App\Http\Controllers\HotelLogoController;
use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

// Language switch: works for guests (login page, stored in session) and users (saved on the user).
Route::post('locale/{locale}', LocaleController::class)
    ->whereIn('locale', ['bn', 'en'])
    ->name('locale.update');

Route::middleware(['auth'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
    Route::get('hotel-logo', HotelLogoController::class)->name('hotel-logo');

    Route::livewire('availability', 'pages::availability.index')->name('availability');

    // Bookings (staff + owner; finer rules in BookingPolicy)
    Route::livewire('bookings', 'pages::bookings.index')->name('bookings.index');
    Route::livewire('bookings/create', 'pages::bookings.form')->name('bookings.create');
    Route::livewire('bookings/{booking}', 'pages::bookings.show')->name('bookings.show');
    Route::livewire('bookings/{booking}/edit', 'pages::bookings.form')->name('bookings.edit');
    Route::get('booking-photos/{photo}', BookingPhotoController::class)->name('bookings.photos.show');

    // Owner only
    Route::middleware('can:manage-users')->group(function () {
        Route::livewire('users', 'pages::users.index')->name('users.index');
        Route::livewire('users/create', 'pages::users.form')->name('users.create');
        Route::livewire('users/{user}/edit', 'pages::users.form')->name('users.edit');
    });

    Route::middleware('can:manage-rooms')->group(function () {
        Route::livewire('rooms', 'pages::rooms.index')->name('rooms.index');
        Route::livewire('rooms/create', 'pages::rooms.form')->name('rooms.create');
        Route::livewire('rooms/{room}/edit', 'pages::rooms.form')->name('rooms.edit');
        Route::livewire('room-types', 'pages::room-types.index')->name('room-types.index');
    });

    Route::livewire('activity-log', 'pages::activity-log.index')
        ->middleware('can:view-activity-log')
        ->name('activity-log');

    Route::livewire('hotel-settings', 'pages::hotel-settings.index')
        ->middleware('can:manage-settings')
        ->name('hotel-settings');
});

require __DIR__.'/settings.php';
