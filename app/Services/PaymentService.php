<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;

/**
 * Manual payments (no gateway). Anyone records; only the owner edits/deletes (PaymentPolicy).
 * Every change is written to the activity log with the booking it belongs to.
 */
class PaymentService
{
    /** @param array{amount:int, method:string, paid_on:string, reference:?string} $data */
    public function record(Booking $booking, array $data, User $by): Payment
    {
        $payment = $booking->payments()->create($data + ['received_by' => $by->id]);

        ActivityLogger::log('created', $payment, "Payment for {$booking->booking_no}", null, $this->summary($payment));

        return $payment;
    }

    public function update(Payment $payment, array $data): Payment
    {
        $before = $this->summary($payment);
        $payment->update($data);

        ActivityLogger::log('updated', $payment, "Payment for {$payment->booking->booking_no}", $before, $this->summary($payment));

        return $payment;
    }

    public function delete(Payment $payment): void
    {
        $before = $this->summary($payment);
        $bookingNo = $payment->booking->booking_no;
        $payment->delete();

        ActivityLogger::log('deleted', $payment, "Payment for {$bookingNo}", $before, null);
    }

    private function summary(Payment $payment): array
    {
        return [
            'amount' => $payment->amount,
            'method' => $payment->method->value,
            'paid_on' => $payment->paid_on->toDateString(),
            'reference' => $payment->reference,
        ];
    }
}
