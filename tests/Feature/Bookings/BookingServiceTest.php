<?php

use App\Enums\BookingStatus;
use App\Exceptions\BookingConflictException;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingNight;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->service = app(BookingService::class);
    $this->staff = User::factory()->staff()->create();
    $this->actingAs($this->staff);
    $this->r101 = Room::factory()->create(['number' => '101', 'general_rent' => 2000, 'weekend_rent' => 2500]);
    $this->r102 = Room::factory()->create(['number' => '102', 'general_rent' => 3000, 'weekend_rent' => 3500]);
});

test('creates a booking with guest, rooms, nightly rents, persons and a booking number', function () {
    // Thu 10 → Sun 13 Dec 2026: Thu, Fri, Sat nights
    $booking = $this->service->create(bookingData([
        'check_in' => '2026-12-10', 'check_out' => '2026-12-13',
        'persons' => [['name' => 'Karim', 'age' => 30, 'id_number' => null], ['name' => '', 'age' => null, 'id_number' => null]],
    ], [$this->r101->id, $this->r102->id]), $this->staff);

    expect($booking->booking_no)->toBe(Booking::numberFor($booking->id))
        ->and($booking->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->created_by)->toBe($this->staff->id)
        ->and($booking->guest->phone)->toBe('01711000000')
        ->and($booking->rooms)->toHaveCount(2)
        ->and($booking->nights)->toHaveCount(6)
        ->and($booking->totalAmount())->toBe((2000 + 2500 + 2500) + (3000 + 3500 + 3500))
        ->and($booking->persons->pluck('name')->all())->toBe(['Karim'])
        ->and(ActivityLog::query()->where(['action' => 'created', 'subject_id' => $booking->id])->exists())->toBeTrue();
});

test('custom rent override is stored as final per-night amounts', function () {
    $data = bookingData(['check_in' => '2026-12-10', 'check_out' => '2026-12-13'], $this->r101->id);
    $data['rooms'][0] = ['room_id' => $this->r101->id, 'rent_mode' => 'total', 'amount' => 5000];

    $booking = $this->service->create($data, $this->staff);

    expect($booking->nights()->orderBy('night_date')->pluck('rent')->all())->toBe([1666, 1667, 1667])
        ->and($booking->nights()->where('is_custom', false)->count())->toBe(0)
        ->and($booking->totalAmount())->toBe(5000);
});

test('double booking the same room for overlapping dates is refused', function (string $in, string $out) {
    $this->service->create(bookingData(['check_in' => '2026-12-10', 'check_out' => '2026-12-13'], $this->r101->id), $this->staff);

    expect(fn () => $this->service->create(bookingData(['check_in' => $in, 'check_out' => $out], $this->r101->id), $this->staff))
        ->toThrow(BookingConflictException::class);

    expect(Booking::count())->toBe(1);
})->with([
    'same dates' => ['2026-12-10', '2026-12-13'],
    'starts inside' => ['2026-12-12', '2026-12-15'],
    'ends inside' => ['2026-12-08', '2026-12-11'],
    'surrounds' => ['2026-12-01', '2026-12-20'],
    'one night inside' => ['2026-12-11', '2026-12-12'],
]);

test('checkout day can be the next guest\'s check-in day (both directions)', function () {
    $this->service->create(bookingData(['check_in' => '2026-12-10', 'check_out' => '2026-12-13'], $this->r101->id), $this->staff);

    $after = $this->service->create(bookingData(['check_in' => '2026-12-13', 'check_out' => '2026-12-15'], $this->r101->id), $this->staff);
    $before = $this->service->create(bookingData(['check_in' => '2026-12-08', 'check_out' => '2026-12-10'], $this->r101->id), $this->staff);

    expect($after->exists)->toBeTrue()->and($before->exists)->toBeTrue()->and(Booking::count())->toBe(3);
});

test('the conflict names only the booked rooms and nothing is saved', function () {
    $this->service->create(bookingData([], $this->r102->id), $this->staff);

    try {
        $this->service->create(bookingData([], [$this->r101->id, $this->r102->id]), $this->staff);
        $this->fail('Expected a conflict');
    } catch (BookingConflictException $e) {
        expect($e->roomNumbers)->toBe(['102'])->and($e->getMessage())->toContain('102');
    }

    expect(Booking::count())->toBe(1)->and(Guest::count())->toBe(1);
});

test('a cancelled booking does not block the room', function () {
    $first = $this->service->create(bookingData([], $this->r101->id), $this->staff);
    $this->service->cancel($first, $this->staff);

    $second = $this->service->create(bookingData([], $this->r101->id), $this->staff);

    expect($second->exists)->toBeTrue()
        ->and($first->fresh()->cancelled_by)->toBe($this->staff->id)
        ->and(BookingNight::query()->whereNull('active_flag')->count())->toBe(2);
});

test('restoring a cancelled booking fails if its room was re-booked, and works otherwise', function () {
    $old = $this->service->create(bookingData([], $this->r101->id), $this->staff);
    $this->service->cancel($old, $this->staff);
    $new = $this->service->create(bookingData([], $this->r101->id), $this->staff);

    expect(fn () => $this->service->restore($old->fresh(), $this->staff))->toThrow(BookingConflictException::class);
    expect($old->fresh()->isCancelled())->toBeTrue();

    $this->service->cancel($new, $this->staff);
    $this->service->restore($old->fresh(), $this->staff);
    expect($old->fresh()->isCancelled())->toBeFalse()
        ->and($old->fresh()->cancelled_by)->toBeNull();
});

test('editing a booking does not conflict with itself', function () {
    $booking = $this->service->create(bookingData(['check_in' => '2026-12-10', 'check_out' => '2026-12-12'], $this->r101->id), $this->staff);

    $updated = $this->service->update($booking, bookingData(['check_in' => '2026-12-11', 'check_out' => '2026-12-14'], $this->r101->id), $this->staff);

    expect($updated->check_out->toDateString())->toBe('2026-12-14')
        ->and($updated->nights()->count())->toBe(3);
});

test('editing into another booking\'s dates is refused and leaves the booking unchanged', function () {
    $this->service->create(bookingData(['check_in' => '2026-12-14', 'check_out' => '2026-12-16'], $this->r101->id), $this->staff);
    $booking = $this->service->create(bookingData(['check_in' => '2026-12-10', 'check_out' => '2026-12-12'], $this->r101->id), $this->staff);

    expect(fn () => $this->service->update($booking, bookingData(['check_in' => '2026-12-10', 'check_out' => '2026-12-15'], $this->r101->id), $this->staff))
        ->toThrow(BookingConflictException::class);

    expect($booking->fresh()->check_out->toDateString())->toBe('2026-12-12')
        ->and($booking->nights()->count())->toBe(2);
});

test('editing keeps payments and logs before/after', function () {
    $booking = $this->service->create(bookingData([], $this->r101->id), $this->staff);
    Payment::factory()->for($booking)->create(['amount' => 1000]);

    $this->service->update($booking, bookingData([], $this->r102->id), $this->staff);

    $log = ActivityLog::query()->where('action', 'updated')->sole();
    expect($booking->payments()->count())->toBe(1)
        ->and($booking->fresh()->rooms->pluck('number')->all())->toBe(['102'])
        ->and($log->changes['before']['rooms'])->toBe('101')
        ->and($log->changes['after']['rooms'])->toBe('102');
});

test('a disabled room cannot be booked, but an existing booking may keep it', function () {
    $booking = $this->service->create(bookingData([], $this->r101->id), $this->staff);
    $this->r101->update(['is_active' => false]);

    expect(fn () => $this->service->create(bookingData(['check_in' => '2026-12-20', 'check_out' => '2026-12-21'], $this->r101->id), $this->staff))
        ->toThrow(BookingConflictException::class);

    $this->service->update($booking, bookingData(['notes' => 'late arrival'], $this->r101->id), $this->staff);
    expect($booking->fresh()->notes)->toBe('late arrival');
});

test('zero-night bookings are rejected', function () {
    expect(fn () => $this->service->create(bookingData(['check_in' => '2026-12-10', 'check_out' => '2026-12-10'], $this->r101->id), $this->staff))
        ->toThrow(InvalidArgumentException::class);
});

test('guest is reused by chosen id, or by same phone and name; otherwise created', function () {
    $this->service->create(bookingData(['check_in' => '2026-12-01', 'check_out' => '2026-12-02'], $this->r101->id), $this->staff);
    $rahim = Guest::query()->sole();

    // Same phone + name → same guest, new address saved
    $this->service->create(bookingData(['check_in' => '2026-12-02', 'check_out' => '2026-12-03', 'guest' => ['name' => 'Rahim Uddin', 'phone' => '+880 1711-000000', 'address' => 'Sylhet']], $this->r101->id), $this->staff);
    // Same phone, different name (family member) → new guest
    $this->service->create(bookingData(['check_in' => '2026-12-03', 'check_out' => '2026-12-04', 'guest' => ['name' => 'Karim Uddin', 'phone' => '01711000000']], $this->r101->id), $this->staff);
    // Picked from search → that guest, even with a new phone
    $this->service->create(bookingData(['check_in' => '2026-12-04', 'check_out' => '2026-12-05', 'guest' => ['id' => $rahim->id, 'name' => 'Rahim Uddin', 'phone' => '01811000000', 'address' => null]], $this->r101->id), $this->staff);

    expect(Guest::count())->toBe(2)
        ->and($rahim->fresh()->phone)->toBe('01811000000')
        ->and($rahim->fresh()->address)->toBe('Sylhet')
        ->and($rahim->bookings()->count())->toBe(3);
});

test('phone numbers are normalised', function (string $input, string $expected) {
    expect(Guest::normalizePhone($input))->toBe($expected);
})->with([
    ['01711-000 000', '01711000000'],
    ['+8801711000000', '01711000000'],
    ['০১৭১১০০০০০০', '01711000000'],
    ['8801711000000', '01711000000'],
    'partial with country code (search)' => ['+880 1822', '01822'],
]);

test('photos are resized to max 1600px JPEG on the private disk', function () {
    Storage::fake('local');
    $booking = $this->service->create(bookingData([], $this->r101->id), $this->staff);

    $this->service->addPhotos($booking, [UploadedFile::fake()->image('nid.png', 4000, 3000)], $this->staff);

    $photo = $booking->photos()->sole();
    Storage::disk('local')->assertExists($photo->path);
    [$w, $h, $type] = getimagesizefromstring(Storage::disk('local')->get($photo->path));

    expect([$w, $h])->toBe([1600, 1200])
        ->and($type)->toBe(IMAGETYPE_JPEG)
        ->and($photo->path)->toStartWith("booking-photos/{$booking->id}/");
});

test('deleting a booking removes its photo files and keeps a log snapshot', function () {
    Storage::fake('local');
    $owner = User::factory()->owner()->create();
    $booking = $this->service->create(bookingData([], $this->r101->id), $this->staff);
    $this->service->addPhotos($booking, [UploadedFile::fake()->image('a.jpg')], $this->staff);
    $path = $booking->photos()->value('path');

    $this->actingAs($owner);
    $this->service->delete($booking);

    Storage::disk('local')->assertMissing($path);
    expect(Booking::count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'deleted')->sole()->changes['before']['photos'])->toBe([$path]);
});
