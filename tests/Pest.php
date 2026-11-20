<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\MariaDbTestCase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Real-MariaDB tests (locking, overlap queries). Excluded from the default run;
// run them with: php artisan test --group=mariadb
// DatabaseTruncation (not RefreshDatabase): data is really committed, so a second connection
// can see it and lock tests are meaningful. Tables are emptied after each test.
pest()->extend(MariaDbTestCase::class)
    ->use(DatabaseTruncation::class)
    ->group('mariadb')
    ->in('MariaDB');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Valid BookingService input. Override any key, e.g. bookingData(['check_in' => '2026-12-01']).
 *
 * @param  list<int>|int  $roomIds
 */
function bookingData(array $overrides = [], array|int $roomIds = []): array
{
    $rooms = array_map(fn ($id) => ['room_id' => $id, 'rent_mode' => 'auto', 'amount' => null], (array) $roomIds);

    return array_replace([
        'check_in' => '2026-12-10',
        'check_out' => '2026-12-12',
        'adults' => 2,
        'children' => 0,
        'source' => 'phone',
        'notes' => null,
        'guest' => ['id' => null, 'name' => 'Rahim Uddin', 'phone' => '01711000000', 'address' => 'Dhaka', 'id_number' => null],
        'rooms' => $rooms,
        'persons' => [],
    ], $overrides);
}
