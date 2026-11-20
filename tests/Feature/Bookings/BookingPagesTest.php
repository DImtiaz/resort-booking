<?php

use App\Models\Booking;
use App\Models\Guest;
use App\Models\Room;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->staff = User::factory()->staff()->create();
    $this->actingAs($this->staff);
    $this->room = Room::factory()->create(['number' => '101', 'general_rent' => 2000, 'weekend_rent' => 2500]);
    $this->other = Room::factory()->create(['number' => '102']);
});

/** Fill the minimum a phone booking needs. */
function quickBooking(array $set = []): Testable
{
    $component = Livewire::test('pages::bookings.form');
    foreach (array_replace([
        'form.check_in' => '2026-12-10',
        'form.check_out' => '2026-12-12',
        'form.guest_phone' => '01711000000',
        'form.guest_name' => 'Rahim',
    ], $set) as $key => $value) {
        $component->set($key, $value);
    }

    return $component;
}

test('staff can make a booking from the form in a few steps', function () {
    $component = quickBooking()->call('toggleRoom', $this->room->id);

    expect($component->get('grandTotal'))->toBe(4500); // Thu 10 (2000) + Fri 11 weekend (2500)

    $component->call('save')->assertHasNoErrors();

    $booking = Booking::query()->sole();
    $component->assertRedirect(route('bookings.show', $booking));
    expect($booking->totalAmount())->toBe(4500)
        ->and($booking->rooms->pluck('number')->all())->toBe(['101']);
});

test('the form starts with today and one night, or the calendar prefill', function () {
    Livewire::test('pages::bookings.form')
        ->assertSet('form.check_in', today()->toDateString())
        ->assertSet('form.check_out', today()->addDay()->toDateString());

    Livewire::withQueryParams(['room' => $this->room->id, 'date' => '2026-12-24'])
        ->test('pages::bookings.form')
        ->assertSet('form.check_in', '2026-12-24')
        ->assertSet('form.check_out', '2026-12-25')
        ->assertSet('form.rooms.0.room_id', $this->room->id);
});

test('night buttons and moving check-in keep the length of stay', function () {
    Livewire::test('pages::bookings.form')
        ->set('form.check_in', '2026-12-10')
        ->call('setNights', 3)
        ->assertSet('form.check_out', '2026-12-13')
        ->set('form.check_in', '2026-12-20')
        ->assertSet('form.check_out', '2026-12-23');
});

test('booked rooms are flagged for the chosen dates', function () {
    Booking::factory()->dates('2026-12-10', '2026-12-12')->forRoom($this->room)->create();

    $options = quickBooking()->instance()->roomOptions->keyBy(fn ($o) => $o->room->id);

    expect($options[$this->room->id]->booked)->toBeTrue()
        ->and($options[$this->other->id]->booked)->toBeFalse();
});

test('saving a booked room shows a friendly conflict error', function () {
    Booking::factory()->dates('2026-12-10', '2026-12-12')->forRoom($this->room)->create();

    quickBooking()->call('toggleRoom', $this->room->id)->call('save')
        ->assertHasErrors(['form.rooms'])
        ->assertSee(__('bookings.conflict', ['rooms' => '101']));

    expect(Booking::count())->toBe(1);
});

test('form validation', function (array $set, array $errors) {
    $component = quickBooking()->call('toggleRoom', $this->room->id);
    foreach ($set as $key => $value) {
        $component->set($key, $value);
    }
    $component->call('save')->assertHasErrors($errors);
})->with([
    'check-out before check-in' => [['form.check_in' => '2026-12-10', 'form.check_out' => '2026-12-09'], ['form.check_out' => 'after']],
    'too long' => [['form.check_out' => '2027-03-01'], ['form.check_out' => 'before_or_equal']],
    'no phone' => [['form.guest_phone' => ''], ['form.guest_phone' => 'required']],
    'phone too short' => [['form.guest_phone' => '123'], ['form.guest_phone']],
    'no name' => [['form.guest_name' => ''], ['form.guest_name' => 'required']],
    'no adults' => [['form.adults' => 0], ['form.adults' => 'min']],
    'custom rent without amount' => [['form.rooms.0.rent_mode' => 'per_night'], ['form.rooms.0.amount' => 'required_unless']],
    'decimal rent' => [['form.rooms.0.rent_mode' => 'total', 'form.rooms.0.amount' => '1500.5'], ['form.rooms.0.amount' => 'integer']],
]);

test('a booking needs a room', function () {
    quickBooking()->call('save')->assertHasErrors(['form.rooms' => 'required']);
});

test('custom rent updates the preview and is saved', function () {
    $component = quickBooking()->call('toggleRoom', $this->room->id)
        ->set('form.rooms.0.rent_mode', 'per_night')
        ->set('form.rooms.0.amount', '1500');

    expect($component->get('grandTotal'))->toBe(3000);

    $component->call('save')->assertHasNoErrors();
    expect(Booking::query()->sole()->totalAmount())->toBe(3000);
});

test('typing a phone number finds returning guests and fills their details', function () {
    $guest = Guest::factory()->create(['name' => 'Salma', 'phone' => '01899123456', 'address' => 'Khulna']);

    $component = Livewire::test('pages::bookings.form')->set('form.guest_phone', '99123');
    expect($component->instance()->guestMatches->pluck('id')->all())->toBe([$guest->id]);

    $component->call('useGuest', $guest->id)
        ->assertSet('form.guest_name', 'Salma')
        ->assertSet('form.guest_address', 'Khulna')
        ->assertSet('form.guest_id', $guest->id)
        ->set('form.guest_phone', '01700000000')
        ->assertSet('form.guest_id', null);
});

test('photos can be added from the form', function () {
    Storage::fake('local');

    quickBooking()->call('toggleRoom', $this->room->id)
        ->set('photos', [UploadedFile::fake()->image('nid.jpg', 3000, 2000)])
        ->call('save')->assertHasNoErrors();

    expect(Booking::query()->sole()->photos)->toHaveCount(1);
});

test('editing loads the booking, keeps custom rent and saves changes', function () {
    $data = bookingData(['check_in' => '2026-12-10', 'check_out' => '2026-12-12'], $this->room->id);
    $data['rooms'][0] = ['room_id' => $this->room->id, 'rent_mode' => 'per_night', 'amount' => 1800];
    $booking = app(BookingService::class)->create($data, $this->staff);

    Livewire::test('pages::bookings.form', ['booking' => $booking])
        ->assertSet('form.rooms.0.rent_mode', 'per_night')
        ->assertSet('form.rooms.0.amount', 1800)
        ->set('form.check_out', '2026-12-13')
        ->call('save')->assertHasNoErrors()
        ->assertRedirect(route('bookings.show', $booking));

    expect($booking->fresh()->totalAmount())->toBe(5400);
});

test('booking page shows details; staff can cancel but not delete', function () {
    $booking = app(BookingService::class)->create(bookingData([], $this->room->id), $this->staff);

    $this->get(route('bookings.show', $booking))->assertOk()
        ->assertSee('Rahim Uddin')->assertSee($booking->booking_no)
        ->assertSee('data-test="cancel-booking"', false)
        ->assertDontSee('data-test="delete-booking"', false);

    Livewire::test('pages::bookings.show', ['booking' => $booking])->call('delete')->assertForbidden();
    Livewire::test('pages::bookings.show', ['booking' => $booking])->call('cancel');

    expect($booking->fresh()->isCancelled())->toBeTrue();
});

test('owner can delete from the booking page', function () {
    $booking = app(BookingService::class)->create(bookingData([], $this->room->id), $this->staff);
    $this->actingAs(User::factory()->owner()->create());

    Livewire::test('pages::bookings.show', ['booking' => $booking])
        ->call('delete')->assertRedirect(route('bookings.index'));

    expect(Booking::count())->toBe(0);
});

test('cancelled bookings cannot be edited until restored', function () {
    $booking = Booking::factory()->cancelled()->forRoom($this->room)->create();

    $this->get(route('bookings.edit', $booking))->assertForbidden();
});

test('booking list searches by name, phone and booking number', function () {
    $a = app(BookingService::class)->create(bookingData(['guest' => ['name' => 'Anwar', 'phone' => '01711111111']], $this->room->id), $this->staff);
    $b = app(BookingService::class)->create(bookingData(['guest' => ['name' => 'Bilkis', 'phone' => '01822222222']], $this->other->id), $this->staff);

    $ids = fn (string $term) => Livewire::test('pages::bookings.index')->set('filter', 'all')->set('search', $term)
        ->instance()->bookings->pluck('id')->all();

    expect($ids('anwar'))->toBe([$a->id])
        ->and($ids('0182222'))->toBe([$b->id])
        ->and($ids('+880 1822'))->toBe([$b->id])
        ->and($ids($b->booking_no))->toBe([$b->id]);
});

test('booking list has no money amounts', function () {
    app(BookingService::class)->create(bookingData([], $this->room->id), $this->staff);

    $this->get(route('bookings.index', ['filter' => 'all']))->assertOk()->assertDontSee('৳');
});

test('guest photos need login and are served from private storage', function () {
    Storage::fake('local');
    $booking = app(BookingService::class)->create(bookingData([], $this->room->id), $this->staff);
    app(BookingService::class)->addPhotos($booking, [UploadedFile::fake()->image('x.jpg')], $this->staff);
    $photo = $booking->photos()->sole();

    $this->get(route('bookings.photos.show', $photo))->assertOk();

    auth()->logout();
    $this->get(route('bookings.photos.show', $photo))->assertRedirect(route('login'));
});
