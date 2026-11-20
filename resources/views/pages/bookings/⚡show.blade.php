<?php

use App\Exceptions\BookingConflictException;
use App\Livewire\Forms\PaymentForm;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\BookingService;
use App\Services\PaymentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Booking details with money (total / paid / due of THIS booking — allowed for staff, needed for receipts),
 * payments and, for the owner, the booking's history.
 */
new #[Title('Booking')] class extends Component {
    public Booking $booking;

    public PaymentForm $payment;

    public function mount(Booking $booking): void
    {
        $this->authorize('view', $booking);
        $this->booking = $booking;
    }

    public function cancel(BookingService $service): void
    {
        $this->authorize('cancel', $this->booking);
        $service->cancel($this->booking, auth()->user());
        unset($this->history);
        Flux::toast(variant: 'success', text: __('bookings.cancelled'));
    }

    public function restore(BookingService $service): void
    {
        $this->authorize('restore', $this->booking);
        try {
            $service->restore($this->booking, auth()->user());
            Flux::toast(variant: 'success', text: __('bookings.restored'));
        } catch (BookingConflictException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage(), duration: 8000);
        }
    }

    public function delete(BookingService $service): void
    {
        $this->authorize('delete', $this->booking);
        $service->delete($this->booking);
        Flux::toast(variant: 'success', text: __('bookings.deleted'));
        $this->redirectRoute('bookings.index', navigate: true);
    }

    public function deletePhoto(BookingService $service, int $photoId): void
    {
        $this->authorize('update', $this->booking);
        $service->deletePhoto($this->booking->photos()->findOrFail($photoId));
    }

    // --- Money -------------------------------------------------------------------------------------

    #[Computed]
    public function total(): int
    {
        return $this->booking->totalAmount();
    }

    #[Computed]
    public function paid(): int
    {
        return $this->booking->paidAmount();
    }

    #[Computed]
    public function due(): int
    {
        return $this->total - $this->paid;
    }

    private function refreshMoney(): void
    {
        unset($this->total, $this->paid, $this->due);
    }

    // --- Payments ----------------------------------------------------------------------------------

    public function newPayment(): void
    {
        $this->authorize('create', Payment::class);
        $this->payment->resetForNew();
        $this->payment->amount = max(0, $this->due) ?: '';
        $this->resetValidation();
        $this->modal('payment-form')->show();
    }

    public function editPayment(int $paymentId): void
    {
        $payment = $this->booking->payments()->findOrFail($paymentId);
        $this->authorize('update', $payment);
        $this->payment->setPayment($payment);
        $this->resetValidation();
        $this->modal('payment-form')->show();
    }

    public function savePayment(PaymentService $service): void
    {
        $existing = $this->payment->payment;
        $existing ? $this->authorize('update', $existing) : $this->authorize('create', Payment::class);

        $data = $this->payment->data();

        if ($existing) {
            $service->update($existing, $data);
            Flux::toast(variant: 'success', text: __('payments.updated'));
        } else {
            $service->record($this->booking, $data, auth()->user());
            Flux::toast(variant: 'success', text: __('payments.recorded', ['amount' => format_money($data['amount'])]));
        }

        $this->modal('payment-form')->close();
        $this->payment->resetForNew();
        $this->refreshMoney();
    }

    public function deletePayment(PaymentService $service, int $paymentId): void
    {
        $payment = $this->booking->payments()->findOrFail($paymentId);
        $this->authorize('delete', $payment);
        $service->delete($payment);
        $this->refreshMoney();
        Flux::toast(variant: 'success', text: __('payments.deleted'));
    }

    /** Owner only: everything logged for this booking and its payments. */
    #[Computed]
    public function history(): Collection
    {
        return auth()->user()->can('view-activity-log')
            ? ActivityLog::query()->with('user')->where('booking_id', $this->booking->id)->latest('id')->get()
            : collect();
    }

    public function with(): array
    {
        $this->booking->load(['guest', 'creator', 'canceller', 'bookingRooms.room.roomType', 'bookingRooms.nights', 'persons', 'photos', 'payments.receiver']);

        return [];
    }
}; ?>

@php($b = $booking)
<section class="w-full max-w-3xl">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:heading size="xl" level="1">{{ __('bookings.booking') }} {{ $b->booking_no }}</flux:heading>
            <flux:badge class="mt-2" :color="$b->isCancelled() ? 'red' : 'green'" data-test="status">{{ $b->status->label() }}</flux:badge>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button icon="printer" :href="route('bookings.receipt', $b)" data-test="print-receipt">{{ __('print.print_receipt') }}</flux:button>
            <flux:button icon="document-arrow-down" :href="route('bookings.receipt.pdf', $b)" target="_blank">{{ __('print.receipt_pdf') }}</flux:button>
            @can('update', $b)
                <flux:button icon="pencil-square" :href="route('bookings.edit', $b)" wire:navigate>{{ __('app.actions.edit') }}</flux:button>
            @endcan
            @can('cancel', $b)
                <flux:button icon="x-circle" wire:click="cancel" wire:confirm="{{ __('bookings.cancel_confirm') }}" data-test="cancel-booking">{{ __('bookings.cancel') }}</flux:button>
            @endcan
            @can('restore', $b)
                <flux:button icon="arrow-uturn-left" wire:click="restore" data-test="restore-booking">{{ __('bookings.restore') }}</flux:button>
            @endcan
            @can('delete', $b)
                <flux:button variant="danger" icon="trash" wire:click="delete" wire:confirm="{{ __('bookings.delete_confirm') }}" data-test="delete-booking">{{ __('bookings.delete') }}</flux:button>
            @endcan
        </div>
    </div>

    @if ($b->isCancelled() && $b->cancelled_at)
        <flux:callout icon="x-circle" color="red" class="mb-4">
            {{ __('bookings.cancelled_by', ['name' => $b->canceller?->name ?? '—', 'date' => format_date($b->cancelled_at)]) }}
        </flux:callout>
    @endif

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading>{{ __('bookings.guest') }}</flux:heading>
            <div class="mt-2 text-lg font-semibold">{{ $b->guest->name }}</div>
            <a href="tel:{{ $b->guest->phone }}" class="text-sky-700 underline dark:text-sky-300">{{ $b->guest->phone }}</a>
            @if ($b->guest->address)<div class="text-sm">{{ $b->guest->address }}</div>@endif
            @if ($b->guest->id_number)<div class="text-sm">{{ __('bookings.id_number') }}: {{ $b->guest->id_number }}</div>@endif
        </div>

        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading>{{ __('bookings.dates') }}</flux:heading>
            <div class="mt-2 grid grid-cols-2 gap-2 text-sm">
                <div><div class="text-zinc-500">{{ __('bookings.check_in') }}</div><div class="font-semibold">{{ format_date($b->check_in) }}</div></div>
                <div><div class="text-zinc-500">{{ __('bookings.check_out') }}</div><div class="font-semibold">{{ format_date($b->check_out) }}</div></div>
                <div>{{ trans_choice('bookings.nights_count', $b->nightCount(), ['count' => format_number($b->nightCount())]) }}</div>
                <div>{{ __('bookings.adults') }} {{ format_number($b->adults) }} · {{ __('bookings.children') }} {{ format_number($b->children) }}</div>
                <div class="col-span-2 text-zinc-500">{{ __('bookings.source') }}: {{ $b->source->label() }} · {{ __('bookings.created_by') }}: {{ $b->creator?->name ?? '—' }}</div>
            </div>
        </div>
    </div>

    {{-- Rooms and nightly rents (a single booking's total is allowed for staff) --}}
    <div class="mt-4 grid gap-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:heading>{{ __('bookings.rooms') }}</flux:heading>
        @foreach ($b->bookingRooms as $br)
            <div wire:key="br-{{ $br->id }}" class="grid gap-2 border-b border-zinc-100 pb-3 last:border-0 dark:border-zinc-800">
                <div class="flex justify-between font-medium">
                    <span>{{ $br->room->number }} · {{ $br->room->roomType->name }}</span>
                    <span>{{ format_money($br->nights->sum('rent')) }}</span>
                </div>
                <div class="flex flex-wrap gap-1 text-xs">
                    @foreach ($br->nights as $night)
                        <span @class(['rounded px-2 py-1', 'bg-amber-100 text-amber-900 dark:bg-amber-900 dark:text-amber-100' => $night->is_weekend, 'bg-zinc-100 dark:bg-zinc-800' => ! $night->is_weekend])>
                            {{ format_date($night->night_date) }}: {{ format_money($night->rent) }}@if ($night->is_custom) *@endif
                        </span>
                    @endforeach
                </div>
            </div>
        @endforeach
        <div class="flex justify-between text-lg font-bold">
            <span>{{ __('bookings.total') }}</span>
            <span data-test="booking-total">{{ format_money($b->bookingRooms->flatMap->nights->sum('rent')) }}</span>
        </div>
    </div>

    {{-- Money for this booking (staff may see this; it is needed for receipts) --}}
    <div class="mt-4 grid grid-cols-3 gap-2 text-center" data-test="money-summary">
        <div class="rounded-xl bg-zinc-100 p-3 dark:bg-zinc-800">
            <div class="text-xs text-zinc-500">{{ __('payments.total') }}</div>
            <div class="font-bold" data-test="money-total">{{ format_money($this->total) }}</div>
        </div>
        <div class="rounded-xl bg-emerald-50 p-3 dark:bg-emerald-950">
            <div class="text-xs text-zinc-500">{{ __('payments.paid') }}</div>
            <div class="font-bold text-emerald-700 dark:text-emerald-300" data-test="money-paid">{{ format_money($this->paid) }}</div>
        </div>
        <div @class(['rounded-xl p-3', 'bg-rose-50 dark:bg-rose-950' => $this->due > 0, 'bg-zinc-100 dark:bg-zinc-800' => $this->due <= 0])>
            <div class="text-xs text-zinc-500">{{ $this->due < 0 ? __('payments.overpaid') : __('payments.due') }}</div>
            <div @class(['font-bold', 'text-rose-700 dark:text-rose-300' => $this->due > 0]) data-test="money-due">
                {{ $this->due === 0 ? __('payments.fully_paid') : format_money(abs($this->due)) }}
            </div>
        </div>
    </div>

    <div class="mt-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <div class="mb-2 flex items-center justify-between gap-2">
            <flux:heading>{{ __('payments.title') }}</flux:heading>
            @can('create', App\Models\Payment::class)
                <flux:button size="sm" variant="primary" icon="plus" wire:click="newPayment" data-test="add-payment">{{ __('payments.add') }}</flux:button>
            @endcan
        </div>
        @forelse ($b->payments->sortBy('paid_on') as $pay)
            <div wire:key="pay-{{ $pay->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-zinc-100 py-2 text-sm last:border-0 dark:border-zinc-800">
                <span class="font-semibold">{{ format_money($pay->amount) }}</span>
                <flux:badge size="sm">{{ $pay->method->label() }}</flux:badge>
                <span>{{ format_date($pay->paid_on) }}</span>
                @if ($pay->reference)<span class="text-zinc-500">{{ $pay->reference }}</span>@endif
                <span class="text-xs text-zinc-500">{{ __('payments.received_by') }}: {{ $pay->receiver?->name ?? '—' }}</span>
                <span class="ms-auto flex gap-1">
                    @can('update', $pay)
                        <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="editPayment({{ $pay->id }})" :aria-label="__('payments.edit')" />
                    @endcan
                    @can('delete', $pay)
                        <flux:button size="xs" variant="ghost" icon="trash" wire:click="deletePayment({{ $pay->id }})" wire:confirm="{{ __('payments.delete_confirm') }}" :aria-label="__('app.actions.delete')" data-test="delete-payment-{{ $pay->id }}" />
                    @endcan
                </span>
            </div>
        @empty
            <flux:text>{{ __('payments.none') }}</flux:text>
        @endforelse
    </div>

    <flux:modal name="payment-form" class="w-full max-w-md">
        <form wire:submit="savePayment" class="grid gap-5">
            <flux:heading size="lg">{{ $payment->payment ? __('payments.edit') : __('payments.add') }}</flux:heading>
            <div class="grid gap-2">
                <flux:input type="number" inputmode="numeric" min="1" step="1" wire:model.live.debounce.300ms="payment.amount" :label="__('payments.amount')" required data-test="payment-amount" />
                @if (! $payment->payment && $this->due > 0 && is_numeric($payment->amount) && (int) $payment->amount > $this->due)
                    <flux:text class="text-amber-700 dark:text-amber-300">{{ __('payments.more_than_due', ['due' => format_money($this->due)]) }}</flux:text>
                @endif
            </div>
            {{-- Wrapping pills (a segmented control with 5 options overflows on phones) --}}
            <fieldset class="grid gap-2">
                <legend class="mb-2 text-sm font-medium">{{ __('payments.method') }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach (App\Enums\PaymentMethod::options() as $value => $label)
                        <label class="cursor-pointer">
                            <input type="radio" wire:model="payment.method" value="{{ $value }}" class="peer sr-only">
                            <span class="flex min-h-11 items-center rounded-lg border border-zinc-200 px-4 text-sm peer-checked:border-zinc-900 peer-checked:bg-zinc-900 peer-checked:text-white peer-focus-visible:ring-2 dark:border-zinc-700 dark:peer-checked:border-white dark:peer-checked:bg-white dark:peer-checked:text-zinc-900">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                <flux:error name="payment.method" />
            </fieldset>
            <div class="min-w-0"><flux:input type="date" wire:model="payment.paid_on" :label="__('payments.paid_on')" :max="today()->toDateString()" required /></div>
            <flux:input wire:model="payment.reference" :label="__('payments.reference')" :placeholder="__('payments.reference_hint')" />
            <div class="flex gap-2">
                <flux:button type="submit" variant="primary" class="flex-1" data-test="save-payment">{{ __('app.actions.save') }}</flux:button>
                <flux:modal.close><flux:button type="button">{{ __('app.actions.cancel') }}</flux:button></flux:modal.close>
            </div>
        </form>
    </flux:modal>

    @if ($b->notes)
        <div class="mt-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading>{{ __('bookings.notes') }}</flux:heading>
            <p class="mt-1 whitespace-pre-line">{{ $b->notes }}</p>
        </div>
    @endif

    @if ($b->persons->isNotEmpty())
        <div class="mt-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading>{{ __('bookings.persons') }}</flux:heading>
            <ul class="mt-2 grid gap-1 text-sm">
                @foreach ($b->persons as $person)
                    <li>{{ $person->name }}@if ($person->age) · {{ format_number($person->age) }}@endif @if ($person->id_number) · {{ $person->id_number }}@endif</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($b->photos->isNotEmpty())
        <div class="mt-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading>{{ __('bookings.photos') }}</flux:heading>
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach ($b->photos as $photo)
                    <div wire:key="photo-{{ $photo->id }}" class="relative">
                        <a href="{{ route('bookings.photos.show', $photo) }}" target="_blank">
                            <img src="{{ route('bookings.photos.show', $photo) }}" alt="" class="size-24 rounded object-cover" loading="lazy">
                        </a>
                        @can('update', $b)
                            <button type="button" wire:click="deletePhoto({{ $photo->id }})" wire:confirm="{{ __('app.are_you_sure') }}"
                                    class="absolute -end-2 -top-2 rounded-full bg-zinc-900 p-1 text-white" aria-label="{{ __('bookings.delete_photo') }}">
                                <flux:icon name="x-mark" class="size-4" />
                            </button>
                        @endcan
                    </div>
                @endforeach
            </div>
        </div>
    @endif
    @if ($this->history->isNotEmpty())
        <details class="mt-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="booking-history">
            <summary class="cursor-pointer font-medium">{{ __('activity.history') }} ({{ format_number($this->history->count()) }})</summary>
            <div class="mt-2 grid gap-2">
                @foreach ($this->history as $log)
                    <x-activity-entry :log="$log" wire:key="log-{{ $log->id }}" />
                @endforeach
            </div>
        </details>
    @endif
</section>
