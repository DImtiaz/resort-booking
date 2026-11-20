<?php

use App\Exceptions\BookingConflictException;
use App\Models\Booking;
use App\Models\BookingPhoto;
use App\Services\BookingService;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Booking details. Phase 6 adds payments (total / paid / due) and its activity history. */
new #[Title('Booking')] class extends Component {
    public Booking $booking;

    public function mount(Booking $booking): void
    {
        $this->authorize('view', $booking);
        $this->booking = $booking;
    }

    public function cancel(BookingService $service): void
    {
        $this->authorize('cancel', $this->booking);
        $service->cancel($this->booking, auth()->user());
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

    public function with(): array
    {
        $this->booking->load(['guest', 'creator', 'canceller', 'bookingRooms.room.roomType', 'bookingRooms.nights', 'persons', 'photos']);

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
</section>
