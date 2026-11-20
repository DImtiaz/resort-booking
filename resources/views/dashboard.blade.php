{{-- Placeholder until Phase 7 (today's arrivals/departures, owner money cards). --}}
<x-layouts::app :title="__('nav.dashboard')">
    <flux:heading size="xl" level="1">{{ __('nav.dashboard') }}</flux:heading>
    <flux:text class="mt-2">{{ auth()->user()->name }} · {{ auth()->user()->role->label() }} · {{ format_date(today()) }}</flux:text>
</x-layouts::app>
