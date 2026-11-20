<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Guest;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Booking list with search. No money shown here (lists are not for money totals). */
new #[Title('Bookings')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'upcoming')]
    public string $filter = 'upcoming';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function bookings()
    {
        $today = today()->toDateString();
        $term = trim($this->search);
        $phone = Guest::normalizePhone($term);

        return Booking::query()
            ->with(['guest', 'rooms'])
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term, $phone) {
                $q->where('booking_no', 'like', "%{$term}%")
                    ->orWhereHas('guest', fn ($g) => $g->where('name', 'like', "%{$term}%")
                        ->when(strlen($phone) >= 3, fn ($g) => $g->orWhere('phone', 'like', "%{$phone}%")));
            }))
            ->when($this->filter === 'upcoming', fn ($q) => $q->active()->where('check_out', '>=', $today)->orderBy('check_in'))
            ->when($this->filter === 'past', fn ($q) => $q->active()->where('check_out', '<', $today)->orderByDesc('check_in'))
            ->when($this->filter === 'cancelled', fn ($q) => $q->where('status', BookingStatus::Cancelled)->orderByDesc('check_in'))
            ->when($this->filter === 'all', fn ($q) => $q->orderByDesc('check_in'))
            ->paginate(20);
    }
}; ?>

<section class="w-full">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <flux:heading size="xl" level="1">{{ __('bookings.title') }}</flux:heading>
        <flux:button variant="primary" icon="plus" :href="route('bookings.create')" wire:navigate>{{ __('bookings.new') }}</flux:button>
    </div>

    <div class="mb-4 grid gap-3">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('bookings.search')" clearable data-test="booking-search" />
        <flux:radio.group wire:model.live="filter" variant="segmented" size="sm">
            <flux:radio value="upcoming" :label="__('bookings.filter_upcoming')" />
            <flux:radio value="past" :label="__('bookings.filter_past')" />
            <flux:radio value="cancelled" :label="__('bookings.filter_cancelled')" />
            <flux:radio value="all" :label="__('bookings.filter_all')" />
        </flux:radio.group>
    </div>

    <div class="grid gap-2">
        @forelse ($this->bookings as $b)
            <a wire:key="b-{{ $b->id }}" href="{{ route('bookings.show', $b) }}" wire:navigate
               class="grid gap-1 rounded-xl border border-zinc-200 p-3 hover:border-zinc-400 dark:border-zinc-700 {{ $b->isCancelled() ? 'opacity-60' : '' }}">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-semibold">{{ $b->guest->name }}</span>
                    <span class="text-xs text-zinc-500">{{ $b->booking_no }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-zinc-600 dark:text-zinc-300">
                    <span>{{ format_date($b->check_in) }} → {{ format_date($b->check_out) }}</span>
                    <span>{{ __('bookings.rooms') }}: {{ $b->rooms->pluck('number')->implode(', ') }}</span>
                    <span>{{ $b->guest->phone }}</span>
                    @if ($b->isCancelled())
                        <flux:badge size="sm" color="red">{{ $b->status->label() }}</flux:badge>
                    @endif
                </div>
            </a>
        @empty
            <flux:text>{{ __('bookings.empty') }}</flux:text>
        @endforelse
    </div>

    <div class="mt-4">{{ $this->bookings->links() }}</div>
</section>
