<?php

use App\Http\Controllers\BackupDownloadController;
use App\Http\Controllers\BookingPhotoController;
use App\Http\Controllers\HotelLogoController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\PrintController;
use App\Http\Controllers\ReportPdfController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

// PWA manifest (public: fetched by the browser before login)
Route::get('manifest.webmanifest', ManifestController::class)->name('manifest');

// Language switch: works for guests (login page, stored in session) and users (saved on the user).
Route::post('locale/{locale}', LocaleController::class)
    ->whereIn('locale', ['bn', 'en'])
    ->name('locale.update');

Route::middleware(['auth'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard.index')->name('dashboard');
    Route::get('hotel-logo', HotelLogoController::class)->name('hotel-logo');

    Route::livewire('availability', 'pages::availability.index')->name('availability');

    // Reports: everyone sees bookings/occupancy; the money section is owner-only (Gate 'view-money').
    Route::livewire('reports', 'pages::reports.index')->name('reports');
    Route::get('reports/pdf', ReportPdfController::class)->name('reports.pdf');

    // Bookings (staff + owner; finer rules in BookingPolicy)
    Route::livewire('bookings', 'pages::bookings.index')->name('bookings.index');
    Route::livewire('bookings/create', 'pages::bookings.form')->name('bookings.create');
    Route::livewire('bookings/{booking}', 'pages::bookings.show')->name('bookings.show');
    Route::livewire('bookings/{booking}/edit', 'pages::bookings.form')->name('bookings.edit');
    Route::get('booking-photos/{photo}', BookingPhotoController::class)->name('bookings.photos.show');

    // Printing (browser print page + PDF from the same template)
    Route::get('bookings/{booking}/receipt', [PrintController::class, 'receipt'])->name('bookings.receipt');
    Route::get('bookings/{booking}/receipt.pdf', [PrintController::class, 'receiptPdf'])->name('bookings.receipt.pdf');
    Route::get('daily-sheet', [PrintController::class, 'dailySheet'])->name('daily-sheet');
    Route::get('daily-sheet.pdf', [PrintController::class, 'dailySheetPdf'])->name('daily-sheet.pdf');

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

    Route::middleware('can:manage-backups')->group(function () {
        Route::livewire('backups', 'pages::backups.index')->name('backups.index');
        Route::get('backups/{name}/download', BackupDownloadController::class)->name('backups.download');
    });

    Route::livewire('activity-log', 'pages::activity-log.index')
        ->middleware('can:view-activity-log')
        ->name('activity-log');

    Route::livewire('hotel-settings', 'pages::hotel-settings.index')
        ->middleware('can:manage-settings')
        ->name('hotel-settings');
});

require __DIR__.'/settings.php';
