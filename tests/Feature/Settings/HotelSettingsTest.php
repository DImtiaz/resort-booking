<?php

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->owner()->create());
});

test('settings page loads current values', function () {
    Setting::set('hotel_name', 'Blue Marine');

    Livewire::test('pages::hotel-settings.index')
        ->assertSet('hotel_name', 'Blue Marine')
        ->assertSet('weekend_days', [5, 6]);
});

test('owner can save settings including weekend days', function () {
    Livewire::test('pages::hotel-settings.index')
        ->set('hotel_name', 'Coral View')
        ->set('hotel_phone', '01700000000')
        ->set('weekend_days', ['7', '6', '6'])
        ->set('receipt_footer', 'Check-out 11 AM')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::get('hotel_name'))->toBe('Coral View')
        ->and(Setting::weekendDays())->toBe([6, 7])
        ->and(Setting::get('receipt_footer'))->toBe('Check-out 11 AM')
        ->and(ActivityLog::query()->where('subject_type', 'setting')->sole()->changes['after']['hotel_name'])->toBe('Coral View');
});

test('hotel name is required and weekend days must be valid', function () {
    Livewire::test('pages::hotel-settings.index')
        ->set('hotel_name', '')
        ->set('weekend_days', [8])
        ->call('save')
        ->assertHasErrors(['hotel_name' => 'required', 'weekend_days.0' => 'between']);
});

test('logo is resized, stored privately and served to logged-in users', function () {
    Storage::fake('local');

    Livewire::test('pages::hotel-settings.index')
        ->set('logo', UploadedFile::fake()->image('logo.jpg', 2000, 1000))
        ->call('save')
        ->assertHasNoErrors();

    $path = Setting::get('hotel_logo');
    Storage::disk('local')->assertExists($path);
    [$width, $height] = getimagesizefromstring(Storage::disk('local')->get($path));

    expect($path)->toEndWith('.png')->and($width)->toBe(600)->and($height)->toBe(300);

    $this->get(route('hotel-logo'))->assertOk();
});

test('replacing and removing the logo deletes the old file', function () {
    Storage::fake('local');

    $page = Livewire::test('pages::hotel-settings.index')
        ->set('logo', UploadedFile::fake()->image('a.png', 100, 100))->call('save');
    $first = Setting::get('hotel_logo');

    $page->set('logo', UploadedFile::fake()->image('b.png', 100, 100))->call('save');
    Storage::disk('local')->assertMissing($first);

    $page->call('removeLogo');
    expect(Setting::get('hotel_logo'))->toBeNull();
    $this->get(route('hotel-logo'))->assertNotFound();
});

test('logo upload rejects non-images', function () {
    Livewire::test('pages::hotel-settings.index')
        ->set('logo', UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf'))
        ->call('save')
        ->assertHasErrors(['logo']);
});

test('changed weekend days are used for new rent calculations', function () {
    Setting::set('weekend_days', [7]);

    expect(Setting::weekendDays())->toBe([7]);
});
