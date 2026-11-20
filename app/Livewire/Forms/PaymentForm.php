<?php

namespace App\Livewire\Forms;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use Illuminate\Validation\Rules\Enum;
use Livewire\Form;

class PaymentForm extends Form
{
    public ?Payment $payment = null;

    /** Untyped so validation sees the raw input (see RoomForm). */
    public $amount = '';

    public string $method = 'cash';

    public string $paid_on = '';

    public string $reference = '';

    public function setPayment(Payment $payment): void
    {
        $this->payment = $payment;
        $this->amount = $payment->amount;
        $this->method = $payment->method->value;
        $this->paid_on = $payment->paid_on->toDateString();
        $this->reference = (string) $payment->reference;
    }

    public function resetForNew(): void
    {
        $this->reset();
        $this->paid_on = today()->toDateString();
    }

    protected function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1', 'max:10000000'],
            'method' => ['required', new Enum(PaymentMethod::class)],
            // Payments are recorded on or after... any date (advance or late entry), but not in the future.
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'amount' => __('payments.amount'),
            'method' => __('payments.method'),
            'paid_on' => __('payments.paid_on'),
            'reference' => __('payments.reference'),
        ];
    }

    /** @return array{amount:int, method:string, paid_on:string, reference:?string} */
    public function data(): array
    {
        $v = $this->validate();

        return [
            'amount' => (int) $v['amount'],
            'method' => $v['method'],
            'paid_on' => $v['paid_on'],
            'reference' => filled($v['reference'] ?? null) ? trim($v['reference']) : null,
        ];
    }
}
