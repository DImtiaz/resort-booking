<?php

use App\Models\User;
use App\Support\Format;

test('guests see Bangla by default', function () {
    $this->get(route('login'))->assertOk()
        ->assertSee('<html lang="bn"', false)
        ->assertSee('আপনার অ্যাকাউন্টে লগইন করুন');
});

test('a guest can switch the login page to English (session)', function () {
    $this->from(route('login'))->post(route('locale.update', 'en'))->assertRedirect(route('login'));

    $this->get(route('login'))->assertSee('Log in to your account');
});

test('the user saved language is used', function () {
    $this->actingAs(User::factory()->create(['locale' => 'bn']))->get('/dashboard')->assertSee('ড্যাশবোর্ড');
    $this->actingAs(User::factory()->create(['locale' => 'en']))->get('/dashboard')->assertSee('Dashboard');
});

test('switching language saves it on the user', function () {
    $user = User::factory()->create(['locale' => 'bn']);

    $this->actingAs($user)->from('/dashboard')->post(route('locale.update', 'en'))->assertRedirect('/dashboard');

    expect($user->fresh()->locale)->toBe('en');
});

test('unsupported languages are rejected', function () {
    $this->post('/locale/fr')->assertNotFound();
});

test('every Bangla language file has the same keys as English', function (string $file) {
    $flatten = fn (array $a) => array_keys(Arr::dot($a));

    expect($flatten(require lang_path("bn/{$file}.php")))
        ->toEqualCanonicalizing($flatten(require lang_path("en/{$file}.php")));
})->with(['app', 'nav', 'enums', 'users', 'rooms', 'hotel', 'bookings', 'availability', 'payments', 'activity', 'reports', 'dashboard', 'print', 'backups']);

test('number and money formatting in English', function () {
    app()->setLocale('en');

    expect(Format::number(125000))->toBe('1,25,000')
        ->and(Format::number(999))->toBe('999')
        ->and(Format::number(1000))->toBe('1,000')
        ->and(Format::number(12345678))->toBe('1,23,45,678')
        ->and(Format::money(2500))->toBe('৳ 2,500')
        ->and(Format::date('2026-11-20'))->toBe('20 Nov 2026');
});

test('number, money and date formatting in Bangla', function () {
    app()->setLocale('bn');

    expect(Format::number(125000))->toBe('১,২৫,০০০')
        ->and(Format::money(-500))->toBe('৳ -৫০০')
        ->and(Format::date('2026-11-20'))->toBe('২০ নভেম্বর ২০২৬')
        ->and(Format::weekday('2026-11-20'))->toBe('শুক্র');
});

test('language group files never shadow single-word UI strings (case-insensitive filesystems)', function () {
    // e.g. lang/en/settings.php made __('Settings') return an array on macOS/Windows.
    $groups = array_map(fn ($f) => strtolower(basename($f, '.php')), glob(lang_path('en/*.php')));

    $code = collect(File::allFiles(resource_path('views')))->merge(File::allFiles(app_path()))
        ->map(fn ($f) => $f->getContents())->implode("\n");
    preg_match_all("/__\\(\\s*'([A-Za-z]+)'\\s*[,)]/", $code, $m);

    $clashes = collect($m[1])->unique()->filter(fn ($word) => in_array(strtolower($word), $groups, true))->values()->all();

    expect($clashes)->toBe([]);
});
