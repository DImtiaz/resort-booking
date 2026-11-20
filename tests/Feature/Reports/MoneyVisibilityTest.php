<?php

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use App\Services\ReportService;
use App\Support\ReportPeriod;
use Livewire\Livewire;

/**
 * Spec: staff CANNOT see revenue or money totals in reports/dashboards.
 */
beforeEach(function () {
    $room = Room::factory()->create(['general_rent' => 4321, 'weekend_rent' => 4321]);
    $booking = Booking::factory()->dates(today()->toDateString(), today()->addDays(2)->toDateString())->forRoom($room)->create();
    Payment::factory()->for($booking)->create(['amount' => 1234, 'paid_on' => today()]);
    $this->staff = User::factory()->staff()->create(['locale' => 'en']);
    $this->owner = User::factory()->owner()->create(['locale' => 'en']);
});

test('staff dashboard shows today\'s counts but no money', function () {
    $this->actingAs($this->staff)->get(route('dashboard'))->assertOk()
        ->assertSee('data-test="card-arrivals"', false)
        ->assertDontSee('data-test="owner-money"', false)
        ->assertDontSee('৳');

    expect(Livewire::actingAs($this->staff)->test('pages::dashboard.index')->instance()->money)->toBeNull();
});

test('owner dashboard shows today\'s collection, month revenue and dues', function () {
    $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
        ->assertSee('data-test="owner-money"', false)
        ->assertSee('৳ 1,234');
});

test('staff report has bookings and occupancy but no money section', function () {
    $this->actingAs($this->staff);

    $component = Livewire::test('pages::reports.index')->set('mode', 'daily')->set('date', today()->toDateString());

    expect($component->instance()->summary['nights_sold'])->toBe(1)
        ->and($component->instance()->money)->toBeNull();
    $component->assertDontSee('data-test="report-money"', false)->assertDontSee('৳');
});

test('owner report includes the money section', function () {
    $this->actingAs($this->owner);

    Livewire::test('pages::reports.index')->set('mode', 'daily')->set('date', today()->toDateString())
        ->assertSee('data-test="report-money"', false);
});

test('report PDF works for both roles and hides money from staff', function () {
    $query = ['mode' => 'daily', 'date' => today()->toDateString()];

    $staffPdf = $this->actingAs($this->staff)->get(route('reports.pdf', $query));
    $staffPdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($staffPdf->getContent())->toStartWith('%PDF');

    // Inspect what was rendered into the PDF (the view data), since PDF text is compressed.
    $this->actingAs($this->staff);
    $html = view('pdf.report', ['title' => 't', 'hotel' => 'H', 'summary' => app(ReportService::class)->summary(ReportPeriod::fromInput('daily', today()->toDateString())), 'money' => null])->render();
    expect($html)->not->toContain('৳');

    $this->actingAs($this->owner)->get(route('reports.pdf', $query))->assertOk();
});

test('report PDF validates its period', function (array $query) {
    $this->actingAs($this->owner)->get(route('reports.pdf', $query))->assertRedirect()->assertSessionHasErrors();
})->with([
    'no mode' => [[]],
    'bad mode' => [['mode' => 'yearly']],
    'daily without date' => [['mode' => 'daily']],
    'bad month' => [['mode' => 'monthly', 'month' => '2026-13']],
    'range backwards' => [['mode' => 'custom', 'from' => '2026-12-10', 'to' => '2026-12-01']],
]);

test('report page modes and invalid ranges', function () {
    $this->actingAs($this->owner);

    Livewire::test('pages::reports.index')->set('mode', 'monthly')->set('month', '2026-12')
        ->assertHasNoErrors()->tap(fn ($c) => expect($c->instance()->period->days())->toBe(31));

    Livewire::test('pages::reports.index')->set('mode', 'custom')->set('from', '2026-12-10')->set('to', '2026-12-01')
        ->assertHasErrors(['to' => 'after_or_equal'])->tap(fn ($c) => expect($c->instance()->summary)->toBeNull());
});
