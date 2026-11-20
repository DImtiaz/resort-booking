<?php

use App\Services\ReportService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component {
    #[Computed]
    public function today(): array
    {
        return app(ReportService::class)->today();
    }

    /** Owner only — never computed for staff. */
    #[Computed]
    public function money(): ?array
    {
        return Gate::allows('view-money') ? app(ReportService::class)->todayMoney() : null;
    }
}; ?>

@php($t = $this->today)
<section class="w-full">
    <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
        <flux:heading size="xl" level="1">{{ __('dashboard.title') }}</flux:heading>
        <div class="flex items-center gap-2">
            <flux:text>{{ \App\Support\Format::weekday($t['date']) }}, {{ format_date($t['date']) }}</flux:text>
            <flux:button size="sm" icon="printer" :href="route('daily-sheet')" data-test="daily-sheet">{{ __('dashboard.daily_sheet') }}</flux:button>
        </div>
    </div>

    {{-- Today at a glance --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ([
            ['label' => __('dashboard.arrivals'), 'value' => $t['arrivals']->count(), 'test' => 'arrivals', 'class' => 'bg-sky-50 dark:bg-sky-950'],
            ['label' => __('dashboard.departures'), 'value' => $t['departures']->count(), 'test' => 'departures', 'class' => 'bg-amber-50 dark:bg-amber-950'],
            ['label' => __('dashboard.occupied_tonight'), 'value' => $t['occupied_count'], 'test' => 'occupied', 'class' => 'bg-rose-50 dark:bg-rose-950'],
            ['label' => __('dashboard.free_tonight'), 'value' => $t['free_rooms']->count(), 'test' => 'free', 'class' => 'bg-emerald-50 dark:bg-emerald-950'],
        ] as $card)
            <div class="rounded-xl p-4 {{ $card['class'] }}" data-test="card-{{ $card['test'] }}">
                <div class="text-sm text-zinc-600 dark:text-zinc-300">{{ $card['label'] }}</div>
                <div class="text-3xl font-bold">{{ format_number($card['value']) }}</div>
            </div>
        @endforeach
    </div>

    {{-- Owner only --}}
    @can('view-money')
        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3" data-test="owner-money">
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="text-sm text-zinc-500">{{ __('dashboard.collected_today') }}</div>
                <div class="text-2xl font-bold">{{ format_money($this->money['collected_today']) }}</div>
            </div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="text-sm text-zinc-500">{{ __('dashboard.month_revenue') }}</div>
                <div class="text-2xl font-bold">{{ format_money($this->money['month_revenue']) }}</div>
            </div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="text-sm text-zinc-500">{{ __('dashboard.outstanding') }}</div>
                <div class="text-2xl font-bold text-rose-700 dark:text-rose-300">{{ format_money($this->money['outstanding']) }}</div>
            </div>
        </div>
    @endcan

    <div class="mt-6 grid gap-4 lg:grid-cols-2">
        @foreach (['arrivals' => __('dashboard.arrivals'), 'departures' => __('dashboard.departures'), 'staying' => __('dashboard.staying')] as $key => $title)
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:heading class="mb-2">{{ $title }} ({{ format_number($t[$key]->count()) }})</flux:heading>
                @forelse ($t[$key] as $b)
                    <a wire:key="{{ $key }}-{{ $b->id }}" href="{{ route('bookings.show', $b) }}" wire:navigate
                       class="flex min-h-12 items-center justify-between gap-2 border-b border-zinc-100 py-2 last:border-0 dark:border-zinc-800">
                        <span>
                            <span class="font-medium">{{ $b->guest->name }}</span>
                            <span class="block text-xs text-zinc-500">{{ $b->guest->phone }}</span>
                        </span>
                        <span class="text-sm font-semibold">{{ $b->rooms->pluck('number')->implode(', ') }}</span>
                    </a>
                @empty
                    <flux:text>{{ __('dashboard.none') }}</flux:text>
                @endforelse
            </div>
        @endforeach

        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading class="mb-2">{{ __('dashboard.free_tonight') }} ({{ format_number($t['free_rooms']->count()) }})</flux:heading>
            <div class="flex flex-wrap gap-2">
                @forelse ($t['free_rooms'] as $room)
                    <a href="{{ route('bookings.create', ['room' => $room->id, 'date' => $t['date']->toDateString()]) }}" wire:navigate
                       class="flex min-h-11 items-center rounded-lg bg-emerald-50 px-3 font-semibold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                        {{ $room->number }}
                    </a>
                @empty
                    <flux:text>{{ __('dashboard.none') }}</flux:text>
                @endforelse
            </div>
        </div>
    </div>
</section>
