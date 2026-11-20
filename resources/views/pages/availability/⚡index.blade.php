<?php

use App\Services\AvailabilityService;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Main screen: room × date grid (rows = rooms, columns = days) and a "free rooms" search.
 * Plain Blade table (no calendar library): sticky room column + horizontal scroll on phones.
 */
new #[Title('Availability')] class extends Component {
    public const DAY_OPTIONS = [7, 14, 30];

    #[Url(except: '')]
    public string $start = '';

    #[Url(except: 14)]
    public int $days = 14;

    // Free-rooms search
    #[Url(as: 'from', except: '')]
    public string $searchFrom = '';

    #[Url(as: 'to', except: '')]
    public string $searchTo = '';

    /** @var list<int> rooms ticked in the search results */
    public array $selected = [];

    public function mount(): void
    {
        $this->start = $this->parse($this->start)?->toDateString() ?? today()->toDateString();
        $this->days = in_array($this->days, self::DAY_OPTIONS, true) ? $this->days : 14;
    }

    private function parse(string $date): ?CarbonImmutable
    {
        return rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $date), null, false);
    }

    public function shift(int $direction): void
    {
        $step = $this->days === 30 ? 30 : 7;
        $this->start = CarbonImmutable::parse($this->start)->addDays($direction * $step)->toDateString();
    }

    public function goToday(): void
    {
        $this->start = today()->toDateString();
    }

    public function updatedStart(): void
    {
        $this->start = $this->parse($this->start)?->toDateString() ?? today()->toDateString();
    }

    public function updatedDays(): void
    {
        $this->days = in_array((int) $this->days, self::DAY_OPTIONS, true) ? (int) $this->days : 14;
    }

    #[Computed]
    public function dayList(): array
    {
        return app(AvailabilityService::class)->days(CarbonImmutable::parse($this->start), $this->days);
    }

    #[Computed]
    public function grid(): Collection
    {
        return app(AvailabilityService::class)->grid(CarbonImmutable::parse($this->start), $this->days);
    }

    // --- Free rooms search ---------------------------------------------------------------------

    public function searchFree(): void
    {
        $this->validate([
            'searchFrom' => ['required', 'date_format:Y-m-d'],
            'searchTo' => ['required', 'date_format:Y-m-d', 'after:searchFrom'],
        ], [], ['searchFrom' => __('availability.from'), 'searchTo' => __('availability.to')]);

        $this->selected = [];
        // Also scroll the grid to the searched dates.
        $this->start = $this->searchFrom;
    }

    #[Computed]
    public function freeRooms(): ?Collection
    {
        $from = $this->parse($this->searchFrom);
        $to = $this->parse($this->searchTo);

        return ($from && $to && $to->gt($from)) ? app(AvailabilityService::class)->freeRooms($from, $to) : null;
    }

    public function bookUrl(array $roomIds): string
    {
        return route('bookings.create', ['room' => implode(',', $roomIds), 'date' => $this->searchFrom, 'to' => $this->searchTo]);
    }
}; ?>

@php
    $weekend = \App\Models\Setting::weekendDays();
    $today = today()->toDateString();
@endphp

<section class="w-full">
    <flux:heading size="xl" level="1" class="mb-4">{{ __('availability.title') }}</flux:heading>

    {{-- Free rooms search --}}
    <details class="mb-6 rounded-xl border border-zinc-200 p-3 dark:border-zinc-700" @if ($searchFrom) open @endif>
        <summary class="min-h-10 cursor-pointer content-center font-medium">{{ __('availability.search_title') }}</summary>
        <form wire:submit="searchFree" class="mt-3 grid grid-cols-2 items-end gap-3 sm:grid-cols-[1fr_1fr_auto]">
            <div class="min-w-0"><flux:input type="date" wire:model="searchFrom" :label="__('availability.from')" data-test="search-from" /></div>
            <div class="min-w-0"><flux:input type="date" wire:model="searchTo" :label="__('availability.to')" data-test="search-to" /></div>
            <flux:button type="submit" variant="primary" icon="magnifying-glass" class="col-span-2 min-h-11 sm:col-span-1">{{ __('availability.search') }}</flux:button>
        </form>

        @if ($this->freeRooms !== null)
            <div class="mt-4 grid gap-2" data-test="free-rooms">
                <flux:text>
                    {{ $this->freeRooms->isEmpty() ? __('availability.none_free') : trans_choice('availability.free_count', $this->freeRooms->count(), ['count' => format_number($this->freeRooms->count())]) }}
                </flux:text>
                @foreach ($this->freeRooms as $free)
                    <label wire:key="free-{{ $free->room->id }}" class="flex min-h-14 items-center gap-3 rounded-lg border border-zinc-200 px-3 dark:border-zinc-700">
                        <input type="checkbox" wire:model.live="selected" value="{{ $free->room->id }}" class="size-5">
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold">{{ $free->room->number }}</span>
                            <span class="block truncate text-xs text-zinc-500">{{ $free->room->roomType->name }} · {{ __('rooms.persons', ['count' => format_number($free->room->capacity)]) }}</span>
                        </span>
                        <span class="text-end text-sm">
                            <span class="font-semibold">{{ format_money($free->total) }}</span>
                            <span class="block text-xs text-zinc-500">{{ __('availability.for_stay') }}</span>
                        </span>
                        <flux:button size="sm" :href="$this->bookUrl([$free->room->id])" wire:navigate>{{ __('availability.book') }}</flux:button>
                    </label>
                @endforeach
                @if (count($selected) > 1)
                    <flux:button variant="primary" :href="$this->bookUrl($selected)" wire:navigate class="min-h-11" data-test="book-selected">
                        {{ __('availability.book_selected', ['count' => format_number(count($selected))]) }}
                    </flux:button>
                @endif
            </div>
        @endif
    </details>

    {{-- Grid navigation --}}
    <div class="mb-3 flex flex-wrap items-center gap-2">
        <flux:button size="sm" icon="chevron-left" wire:click="shift(-1)" :aria-label="__('availability.prev')" />
        <flux:button size="sm" wire:click="goToday">{{ __('availability.today') }}</flux:button>
        <flux:button size="sm" icon="chevron-right" wire:click="shift(1)" :aria-label="__('availability.next')" />
        <input type="date" wire:model.live="start" aria-label="{{ __('availability.go_to_date') }}"
               class="min-h-9 rounded-lg border border-zinc-200 px-2 text-sm dark:border-zinc-700 dark:bg-zinc-900">
        <select wire:model.live="days" class="min-h-9 rounded-lg border border-zinc-200 px-2 text-sm dark:border-zinc-700 dark:bg-zinc-900">
            @foreach ($this::DAY_OPTIONS as $n)
                <option value="{{ $n }}">{{ __('availability.days', ['count' => format_number($n)]) }}</option>
            @endforeach
        </select>
    </div>
    <flux:text class="mb-2 text-xs">{{ __('availability.tap_free') }}</flux:text>

    {{-- Room × date grid --}}
    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700" data-test="availability-grid">
        <table class="w-max min-w-full border-collapse text-sm">
            <thead>
                <tr>
                    <th class="sticky start-0 z-20 min-w-20 border-b border-e border-zinc-200 bg-zinc-50 p-2 text-start dark:border-zinc-700 dark:bg-zinc-900">
                        {{ __('availability.room') }}
                    </th>
                    @foreach ($this->dayList as $day)
                        <th wire:key="h-{{ $day->toDateString() }}"
                            @class(['min-w-14 border-b border-zinc-200 p-1 text-center font-normal dark:border-zinc-700',
                                    'bg-amber-50 dark:bg-amber-950' => in_array($day->dayOfWeekIso, $weekend, true),
                                    '!bg-sky-100 font-semibold dark:!bg-sky-900' => $day->toDateString() === $today])>
                            <div class="text-xs">{{ Format::weekday($day) }}</div>
                            <div>{{ Format::digits((string) $day->day) }}</div>
                            @if ($day->day === 1 || $loop->first)
                                <div class="text-[10px] text-zinc-500">{{ Format::monthName($day->month) }}</div>
                            @endif
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($this->grid as $row)
                    <tr wire:key="r-{{ $row->room->id }}" class="border-b border-zinc-100 last:border-0 dark:border-zinc-800">
                        <th scope="row" class="sticky start-0 z-10 border-e border-zinc-200 bg-white p-2 text-start dark:border-zinc-700 dark:bg-zinc-800 {{ $row->room->is_active ? '' : 'opacity-60' }}">
                            <div class="font-semibold">{{ $row->room->number }}</div>
                            <div class="text-[10px] font-normal text-zinc-500">{{ $row->room->roomType->name }}</div>
                        </th>
                        @foreach ($row->segments as $seg)
                            @if ($seg['type'] === 'free')
                                <td wire:key="c-{{ $row->room->id }}-{{ $seg['date'] }}" class="h-14 p-0.5">
                                    @if ($row->room->is_active)
                                        <a href="{{ route('bookings.create', ['room' => $row->room->id, 'date' => $seg['date']]) }}" wire:navigate
                                           class="flex h-full items-center justify-center rounded-md bg-emerald-50 text-emerald-700 hover:bg-emerald-100 dark:bg-emerald-950 dark:text-emerald-300"
                                           aria-label="{{ __('availability.free') }} {{ $row->room->number }} {{ format_date($seg['date']) }}"
                                           data-test="free-{{ $row->room->id }}-{{ $seg['date'] }}">+</a>
                                    @endif
                                </td>
                            @else
                                <td colspan="{{ $seg['span'] }}" wire:key="c-{{ $row->room->id }}-{{ $seg['date'] }}" class="h-14 p-0.5">
                                    <a href="{{ route('bookings.show', $seg['booking']) }}" wire:navigate
                                       class="flex h-full items-center overflow-hidden rounded-md bg-rose-500 px-2 text-white hover:bg-rose-600"
                                       title="{{ $seg['booking']->guest->name }} · {{ $seg['booking']->booking_no }}"
                                       data-test="booked-{{ $seg['booking']->id }}">
                                        <span class="truncate text-xs font-medium">{{ $seg['booking']->guest->name }}</span>
                                    </a>
                                </td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="mt-2 flex flex-wrap gap-4 text-xs text-zinc-600 dark:text-zinc-300">
        <span class="flex items-center gap-1"><span class="size-3 rounded bg-emerald-100 dark:bg-emerald-950"></span>{{ __('availability.free') }}</span>
        <span class="flex items-center gap-1"><span class="size-3 rounded bg-rose-500"></span>{{ __('availability.booked') }}</span>
        <span class="flex items-center gap-1"><span class="size-3 rounded bg-amber-100 dark:bg-amber-950"></span>{{ __('availability.legend_weekend') }}</span>
    </div>
</section>
