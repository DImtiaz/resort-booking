<?php

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->staff = User::factory()->staff()->create(['locale' => 'en']);
    $this->actingAs($this->staff);
    Setting::set('hotel_name', 'Coral Inn');
    Setting::set('hotel_address', "Saint Martin's Island");
    Setting::set('hotel_phone', '01700-111222');
    Setting::set('receipt_footer', "Check-out 11 AM\nThank you");
    $this->room = Room::factory()->create(['number' => '101', 'general_rent' => 2000, 'weekend_rent' => 2500]);
    // Thu 10 → Sat 12 Dec 2026: Thu 2000 + Fri 2500
    $this->booking = app(BookingService::class)->create(bookingData(['check_in' => '2026-12-10', 'check_out' => '2026-12-12', 'guest' => ['name' => 'Rahim Uddin', 'phone' => '01711000000']], $this->room->id), $this->staff);
    Payment::factory()->for($this->booking)->create(['amount' => 1500, 'method' => 'bkash', 'paid_on' => '2026-11-20', 'reference' => 'TX99']);
});

test('receipt shows hotel details, booking, nightly rents, payments, paid, due and signature lines', function () {
    $this->get(route('bookings.receipt', $this->booking))->assertOk()
        ->assertSeeInOrder(['Coral Inn', 'Saint Martin&#039;s Island', '01700-111222'], false)
        ->assertSee($this->booking->booking_no)
        ->assertSee('Rahim Uddin')->assertSee('01711000000')
        ->assertSeeInOrder(['Thu', '10 Dec 2026', '৳ 2,000', 'Fri', '11 Dec 2026', '(weekend)', '৳ 2,500'])
        ->assertSee('৳ 4,500')                 // total
        ->assertSee('TX99')->assertSee('৳ 1,500') // payment / paid
        ->assertSee('৳ 3,000')                 // due
        ->assertSee('Guest signature')->assertSee('For the hotel')
        ->assertSee('Check-out 11 AM<br />', false);
});

test('receipt follows the user language', function () {
    $this->staff->update(['locale' => 'bn']);

    $this->get(route('bookings.receipt', $this->booking))->assertOk()
        ->assertSee('রসিদ')->assertSee('অতিথির স্বাক্ষর')->assertSee('৳ ৪,৫০০')->assertSee('১০ ডিসেম্বর ২০২৬');
});

test('receipt and daily sheet PDFs embed the bundled Bangla font', function (string $route, array $params) {
    $this->staff->update(['locale' => 'bn']);

    $response = $this->get(route($route, $params));

    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF')
        ->and($response->getContent())->toContain('HindSiliguri');   // embedded font name (subset)
})->with([
    'receipt' => fn () => ['bookings.receipt.pdf', ['booking' => $this->booking->id]],
    'daily sheet' => fn () => ['daily-sheet.pdf', ['date' => '2026-12-11']],
]);

test('daily sheet shows who is in which room tonight, arrivals and departures', function () {
    $other = Room::factory()->create(['number' => '102']);
    $leaving = Booking::factory()->dates('2026-12-09', '2026-12-11')->forRoom($other)->create();

    $this->get(route('daily-sheet', ['date' => '2026-12-11']))->assertOk()
        // Tonight: 101 occupied by Rahim (2nd night), 102 vacant (guest leaves today)
        ->assertSeeInOrder(['101', 'Rahim Uddin', '01711000000', '12 Dec 2026', '102', 'Vacant'])
        ->assertSee($leaving->guest->name)       // in departures
        ->assertSee('Due: '.format_money($leaving->totalAmount()), false);  // per booking (unpaid), never a total
});

test('daily sheet lists a guest arriving today as in their room tonight', function () {
    $this->get(route('daily-sheet', ['date' => '2026-12-10']))->assertOk()
        ->assertSeeInOrder(['101', 'Rahim Uddin'])
        ->assertDontSee('Vacant');
});

test('daily sheet validates the date', function () {
    $this->get(route('daily-sheet', ['date' => 'tomorrow']))->assertRedirect()->assertSessionHasErrors('date');
});

test('printing needs login', function () {
    auth()->logout();

    $this->get(route('bookings.receipt', $this->booking))->assertRedirect(route('login'));
    $this->get(route('daily-sheet'))->assertRedirect(route('login'));
});

test('booking page and dashboard link to printing', function () {
    $this->get(route('bookings.show', $this->booking))->assertSee(route('bookings.receipt', $this->booking));
    $this->get(route('dashboard'))->assertSee(route('daily-sheet'));
});

test('receipt and daily sheet work with a hotel logo, in the browser and as PDF', function () {
    Storage::fake('local');
    Storage::disk('local')->put('settings/logo.png', UploadedFile::fake()->image('l.png', 50, 50)->get());
    Setting::set('hotel_logo', 'settings/logo.png');

    $this->get(route('bookings.receipt', $this->booking))->assertOk()->assertSee(route('hotel-logo'));
    $this->get(route('bookings.receipt.pdf', $this->booking))->assertOk();
    $this->get(route('daily-sheet'))->assertOk()->assertSee(route('hotel-logo'));
    $this->get(route('daily-sheet.pdf'))->assertOk();
});
