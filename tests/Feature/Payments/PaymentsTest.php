<?php

use App\Models\ActivityLog;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use App\Services\BookingService;
use App\Services\PaymentService;
use Livewire\Livewire;

beforeEach(function () {
    $this->staff = User::factory()->staff()->create(['locale' => 'en']);
    $this->owner = User::factory()->owner()->create(['locale' => 'en']);
    $this->actingAs($this->staff);
    $room = Room::factory()->create(['general_rent' => 2000, 'weekend_rent' => 2500]);
    // Mon 14 → Thu 17 Dec 2026: 3 weekday nights = 6000
    $this->booking = app(BookingService::class)->create(bookingData(['check_in' => '2026-12-14', 'check_out' => '2026-12-17'], $room->id), $this->staff);
});

test('payments total, paid and due', function () {
    $service = app(PaymentService::class);
    $service->record($this->booking, ['amount' => 2000, 'method' => 'bkash', 'paid_on' => '2026-11-20', 'reference' => 'TX1'], $this->staff);
    $service->record($this->booking, ['amount' => 1500, 'method' => 'cash', 'paid_on' => '2026-11-20', 'reference' => null], $this->staff);

    expect($this->booking->totalAmount())->toBe(6000)
        ->and($this->booking->paidAmount())->toBe(3500)
        ->and($this->booking->dueAmount())->toBe(2500);

    Livewire::test('pages::bookings.show', ['booking' => $this->booking])
        ->assertSet('total', 6000)->assertSet('paid', 3500)->assertSet('due', 2500)
        ->assertSee(format_money(2500));
});

test('staff can record a payment from the booking page; amount defaults to the due', function () {
    Livewire::test('pages::bookings.show', ['booking' => $this->booking])
        ->call('newPayment')
        ->assertSet('payment.amount', 6000)
        ->assertSet('payment.paid_on', today()->toDateString())
        ->set('payment.amount', '1000')
        ->set('payment.method', 'nagad')
        ->call('savePayment')
        ->assertHasNoErrors()
        ->assertSet('paid', 1000)
        ->assertSet('due', 5000);

    $payment = Payment::query()->sole();
    expect($payment->received_by)->toBe($this->staff->id)
        ->and($payment->method->value)->toBe('nagad')
        ->and(ActivityLog::query()->where(['subject_type' => 'payment', 'action' => 'created', 'booking_id' => $this->booking->id])->exists())->toBeTrue();
});

test('fully paid and overpaid are shown clearly', function () {
    app(PaymentService::class)->record($this->booking, ['amount' => 6000, 'method' => 'cash', 'paid_on' => '2026-11-20', 'reference' => null], $this->staff);
    Livewire::test('pages::bookings.show', ['booking' => $this->booking])->assertSet('due', 0)->assertSee(__('payments.fully_paid'));

    app(PaymentService::class)->record($this->booking, ['amount' => 500, 'method' => 'cash', 'paid_on' => '2026-11-20', 'reference' => null], $this->staff);
    Livewire::test('pages::bookings.show', ['booking' => $this->booking])->assertSet('due', -500)->assertSee(__('payments.overpaid'));
});

test('payment validation', function (string $field, mixed $value, string $rule) {
    Livewire::test('pages::bookings.show', ['booking' => $this->booking])
        ->call('newPayment')
        ->set("payment.{$field}", $value)
        ->call('savePayment')
        ->assertHasErrors(["payment.{$field}" => $rule]);
})->with([
    'zero amount' => ['amount', 0, 'min'],
    'decimal amount' => ['amount', '99.5', 'integer'],
    'empty amount' => ['amount', '', 'required'],
    'unknown method' => ['method', 'paypal', 'Illuminate\Validation\Rules\Enum'],
    'future date' => ['paid_on', '2099-01-01', 'before_or_equal'],
]);

test('staff cannot edit or delete payments', function () {
    $payment = app(PaymentService::class)->record($this->booking, ['amount' => 1000, 'method' => 'cash', 'paid_on' => '2026-11-20', 'reference' => null], $this->staff);

    Livewire::test('pages::bookings.show', ['booking' => $this->booking])
        ->assertDontSee('data-test="delete-payment-'.$payment->id.'"', false)
        ->call('editPayment', $payment->id)->assertForbidden();

    Livewire::test('pages::bookings.show', ['booking' => $this->booking])->call('deletePayment', $payment->id)->assertForbidden();

    expect($payment->fresh())->not->toBeNull();
});

test('owner can edit and delete a payment, both logged with before/after', function () {
    $payment = app(PaymentService::class)->record($this->booking, ['amount' => 1000, 'method' => 'cash', 'paid_on' => '2026-11-20', 'reference' => null], $this->staff);
    $this->actingAs($this->owner);

    Livewire::test('pages::bookings.show', ['booking' => $this->booking])
        ->call('editPayment', $payment->id)
        ->assertSet('payment.amount', 1000)
        ->set('payment.amount', '1200')
        ->call('savePayment')->assertHasNoErrors()
        ->assertSet('paid', 1200)
        ->call('deletePayment', $payment->id)
        ->assertSet('paid', 0);

    $updated = ActivityLog::query()->where(['subject_type' => 'payment', 'action' => 'updated'])->sole();
    $deleted = ActivityLog::query()->where(['subject_type' => 'payment', 'action' => 'deleted'])->sole();

    expect($updated->changes)->toBe(['before' => ['amount' => 1000], 'after' => ['amount' => 1200]])
        ->and($deleted->changes['before']['amount'])->toBe(1200)
        ->and($deleted->booking_id)->toBe($this->booking->id)
        ->and(Payment::count())->toBe(0);
});

test('booking history is shown to the owner only', function () {
    app(PaymentService::class)->record($this->booking, ['amount' => 1000, 'method' => 'cash', 'paid_on' => '2026-11-20', 'reference' => null], $this->staff);

    $this->get(route('bookings.show', $this->booking))->assertDontSee('data-test="booking-history"', false);

    $this->actingAs($this->owner);
    $history = Livewire::test('pages::bookings.show', ['booking' => $this->booking])->instance()->history;

    expect($history->pluck('subject_type')->all())->toBe(['payment', 'booking']);
    $this->get(route('bookings.show', $this->booking))->assertSee('data-test="booking-history"', false);
});

test('payments are recorded even on a cancelled booking (advance kept)', function () {
    app(BookingService::class)->cancel($this->booking, $this->staff);

    Livewire::test('pages::bookings.show', ['booking' => $this->booking->fresh()])
        ->call('newPayment')->set('payment.amount', '500')->call('savePayment')->assertHasNoErrors();

    expect(Payment::count())->toBe(1);
});
