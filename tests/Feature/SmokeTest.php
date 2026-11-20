<?php

use App\Models\Booking;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

/** Every page opens without errors for the right people, with realistic demo data. */
beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->owner = User::query()->where('email', 'owner@hotel.local')->sole();
    $this->staff = User::query()->where('email', 'staff@hotel.local')->sole();
    $this->booking = Booking::query()->active()->has('payments')->first();
});

function pages(Booking $b): array
{
    return [
        // url => owner only?
        '/dashboard' => false,
        '/availability' => false,
        '/availability?from=2026-12-01&to=2026-12-05' => false,
        '/bookings' => false,
        '/bookings?filter=all&search=HB' => false,
        '/bookings/create' => false,
        "/bookings/{$b->id}" => false,
        "/bookings/{$b->id}/edit" => false,
        "/bookings/{$b->id}/receipt" => false,
        "/bookings/{$b->id}/receipt.pdf" => false,
        '/daily-sheet' => false,
        '/daily-sheet.pdf' => false,
        '/reports' => false,
        '/reports?mode=monthly&month='.now()->format('Y-m') => false,
        '/reports/pdf?mode=daily&date='.now()->toDateString() => false,
        '/settings/profile' => false,
        '/rooms' => true,
        '/rooms/create' => true,
        '/rooms/1/edit' => true,
        '/room-types' => true,
        '/users' => true,
        '/users/create' => true,
        '/hotel-settings' => true,
        '/activity-log' => true,
        '/backups' => true,
    ];
}

test('owner can open every page', function () {
    foreach (pages($this->booking) as $url => $ownerOnly) {
        expect($this->actingAs($this->owner)->get($url)->status())->toBe(200, $url);
    }
});

test('staff can open daily pages and is refused owner pages', function () {
    foreach (pages($this->booking) as $url => $ownerOnly) {
        expect($this->actingAs($this->staff)->get($url)->status())->toBe($ownerOnly ? 403 : 200, $url);
    }
});

test('both languages render the main pages', function (string $locale) {
    $this->owner->update(['locale' => $locale]);

    foreach (['/dashboard', '/availability', '/bookings/create', '/reports', "/bookings/{$this->booking->id}"] as $url) {
        $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('<html lang="'.$locale.'"', false);
    }
})->with(['bn', 'en']);
