<?php

use App\Models\Booking;
use App\Models\Guest;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->staff()->create(['locale' => 'en']));
    $this->r101 = Room::factory()->create(['number' => '101', 'sort_order' => 1, 'general_rent' => 2000, 'weekend_rent' => 2500]);
    $this->r102 = Room::factory()->create(['number' => '102', 'sort_order' => 2, 'general_rent' => 3000, 'weekend_rent' => 3500]);
});

test('every logged-in user can open the availability screen', function () {
    $this->get(route('availability'))->assertOk()->assertSee('data-test="availability-grid"', false);
});

test('grid merges a stay into one block and frees the checkout day', function () {
    $guest = Guest::factory()->create(['name' => 'Rahim']);
    $booking = Booking::factory()->for($guest)->dates('2026-12-10', '2026-12-13')->forRoom($this->r101)->create();

    $grid = app(AvailabilityService::class)->grid(CarbonImmutable::parse('2026-12-09'), 7)->keyBy(fn ($r) => $r->room->number);
    $segments = $grid['101']->segments;

    // 9 free | 10-12 booked (3 nights) | 13 free (checkout day) | 14 | 15
    expect(array_column($segments, 'type'))->toBe(['free', 'booked', 'free', 'free', 'free'])
        ->and($segments[1]['span'])->toBe(3)
        ->and($segments[1]['booking']->id)->toBe($booking->id)
        ->and($segments[2]['date'])->toBe('2026-12-13')
        ->and(array_column($grid['102']->segments, 'type'))->toBe(array_fill(0, 7, 'free'));
});

test('back-to-back stays are separate blocks', function () {
    $a = Booking::factory()->dates('2026-12-10', '2026-12-12')->forRoom($this->r101)->create();
    $b = Booking::factory()->dates('2026-12-12', '2026-12-14')->forRoom($this->r101)->create();

    $segments = app(AvailabilityService::class)->grid(CarbonImmutable::parse('2026-12-10'), 4)->first()->segments;

    expect(count($segments))->toBe(2)
        ->and($segments[0]['booking']->id)->toBe($a->id)
        ->and($segments[1]['booking']->id)->toBe($b->id);
});

test('cancelled bookings do not appear', function () {
    Booking::factory()->cancelled()->dates('2026-12-10', '2026-12-12')->forRoom($this->r101)->create();

    $segments = app(AvailabilityService::class)->grid(CarbonImmutable::parse('2026-12-10'), 3)->first()->segments;

    expect(array_column($segments, 'type'))->toBe(['free', 'free', 'free']);
});

test('booked cells link to the booking, free cells to a prefilled new booking', function () {
    $guest = Guest::factory()->create(['name' => 'Salma Begum']);
    $booking = Booking::factory()->for($guest)->dates('2026-12-10', '2026-12-12')->forRoom($this->r101)->create();

    $this->get(route('availability', ['start' => '2026-12-09']))
        ->assertSee('Salma Begum')
        ->assertSee(route('bookings.show', $booking))
        ->assertSee(e(route('bookings.create', ['room' => $this->r102->id, 'date' => '2026-12-10'])), false);
});

test('disabled rooms are hidden unless they have bookings in view', function () {
    $this->r102->update(['is_active' => false]);
    $old = Room::factory()->inactive()->create(['number' => '999', 'sort_order' => 9]);
    Booking::factory()->dates('2026-12-10', '2026-12-11')->forRoom($old)->create();

    $numbers = app(AvailabilityService::class)->grid(CarbonImmutable::parse('2026-12-10'), 3)->map(fn ($r) => $r->room->number)->all();

    expect($numbers)->toBe(['101', '999']);
});

test('navigation moves by a week and back to today', function () {
    Livewire::test('pages::availability.index', ['start' => '2026-12-10'])
        ->call('shift', 1)->assertSet('start', '2026-12-17')
        ->call('shift', -1)->assertSet('start', '2026-12-10')
        ->set('days', 30)->call('shift', 1)->assertSet('start', '2027-01-09')
        ->call('goToday')->assertSet('start', today()->toDateString());
});

test('a bad start date falls back to today', function () {
    Livewire::withQueryParams(['start' => 'not-a-date'])->test('pages::availability.index')->assertSet('start', today()->toDateString());
});

test('free rooms search lists only rooms free for the whole stay, with the stay price', function () {
    Booking::factory()->dates('2026-12-11', '2026-12-12')->forRoom($this->r102)->create();

    $component = Livewire::test('pages::availability.index')
        ->set('searchFrom', '2026-12-10')->set('searchTo', '2026-12-13')
        ->call('searchFree')->assertHasNoErrors()
        ->assertSet('start', '2026-12-10');

    $free = $component->instance()->freeRooms;

    // Thu 10 + Fri 11 (weekend) + Sat 12 (weekend) = 2000 + 2500 + 2500
    expect($free->map(fn ($f) => $f->room->number)->all())->toBe(['101'])
        ->and($free->first()->total)->toBe(7000);
});

test('a room whose guest checks out on the search start day counts as free', function () {
    Booking::factory()->dates('2026-12-08', '2026-12-10')->forRoom($this->r101)->create();

    $free = app(AvailabilityService::class)->freeRooms(CarbonImmutable::parse('2026-12-10'), CarbonImmutable::parse('2026-12-11'));

    expect($free->map(fn ($f) => $f->room->number)->all())->toBe(['101', '102']);
});

test('free rooms search validates the dates', function () {
    Livewire::test('pages::availability.index')
        ->set('searchFrom', '2026-12-10')->set('searchTo', '2026-12-10')
        ->call('searchFree')->assertHasErrors(['searchTo' => 'after']);
});

test('booking several free rooms opens the form with all rooms and dates filled', function () {
    $component = Livewire::test('pages::availability.index')->set('searchFrom', '2026-12-10')->set('searchTo', '2026-12-13');
    $url = $component->instance()->bookUrl([$this->r101->id, $this->r102->id]);

    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    Livewire::withQueryParams($query)->test('pages::bookings.form')
        ->assertSet('form.check_in', '2026-12-10')
        ->assertSet('form.check_out', '2026-12-13')
        ->assertSet('form.rooms.0.room_id', $this->r101->id)
        ->assertSet('form.rooms.1.room_id', $this->r102->id);
});

test('the grid uses a constant number of queries regardless of bookings', function () {
    $count = function (int $bookings) {
        Booking::query()->delete();
        foreach (range(0, $bookings - 1) as $i) {
            $in = CarbonImmutable::parse('2026-12-01')->addDays($i * 2);
            Booking::factory()->dates($in->toDateString(), $in->addDay()->toDateString())->forRoom($i % 2 ? $this->r101 : $this->r102)->create();
        }
        Setting::weekendDays(); // warm the settings cache so only grid queries are counted
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(AvailabilityService::class)->grid(CarbonImmutable::parse('2026-12-01'), 30);

        return count(DB::getQueryLog());
    };

    expect($count(12))->toBe($count(2));
});
