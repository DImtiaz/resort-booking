{{-- Phones/tablets: fixed bottom bar with big tap targets. "Menu" opens the full sidebar. --}}
@php
    $tabs = array_filter([
        ['route' => 'dashboard', 'icon' => 'home', 'label' => __('nav.dashboard')],
        ['route' => 'availability', 'icon' => 'calendar-days', 'label' => __('nav.availability')],
        ['route' => 'bookings.create', 'icon' => 'plus', 'label' => __('nav.new_booking'), 'primary' => true],
        ['route' => 'bookings.index', 'icon' => 'clipboard-document-list', 'label' => __('nav.bookings')],
    ], fn ($t) => Route::has($t['route']));
@endphp

<nav class="fixed inset-x-0 bottom-0 z-40 border-t border-zinc-200 bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden dark:border-zinc-700 dark:bg-zinc-900/95"
     aria-label="{{ __('nav.menu') }}" data-test="mobile-bottom-nav">
    <div class="mx-auto flex max-w-lg items-stretch justify-around">
        @foreach ($tabs as $tab)
            @php($active = request()->routeIs($tab['route']))
            <a href="{{ route($tab['route']) }}" wire:navigate
               class="flex min-h-16 flex-1 flex-col items-center justify-center gap-1 px-1 text-[11px] leading-tight {{ $active ? 'text-zinc-900 dark:text-white font-semibold' : 'text-zinc-500 dark:text-zinc-400' }}">
                @if ($tab['primary'] ?? false)
                    <span class="-mt-5 flex size-12 items-center justify-center rounded-full bg-zinc-900 text-white shadow-lg dark:bg-white dark:text-zinc-900">
                        <flux:icon :name="$tab['icon']" class="size-6" />
                    </span>
                @else
                    <flux:icon :name="$tab['icon']" class="size-6" />
                @endif
                <span class="text-center">{{ $tab['label'] }}</span>
            </a>
        @endforeach

        {{-- Same event Flux's own sidebar toggle dispatches --}}
        <button type="button" x-data x-on:click="$dispatch('flux-sidebar-toggle')" data-test="mobile-menu-button"
                class="flex min-h-16 flex-1 flex-col items-center justify-center gap-1 px-1 text-[11px] text-zinc-500 dark:text-zinc-400">
            <flux:icon name="bars-3" class="size-6" />
            <span>{{ __('nav.menu') }}</span>
        </button>
    </div>
</nav>
