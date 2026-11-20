{{--
    Main navigation. Items only appear once their route exists (pages are added phase by phase),
    and owner-only items are hidden from staff with @can (the routes are protected separately).
--}}
@php
    $daily = [
        ['route' => 'dashboard', 'icon' => 'home', 'label' => __('nav.dashboard')],
        ['route' => 'availability', 'icon' => 'calendar-days', 'label' => __('nav.availability')],
        ['route' => 'bookings.create', 'icon' => 'plus-circle', 'label' => __('nav.new_booking')],
        ['route' => 'bookings.index', 'icon' => 'clipboard-document-list', 'label' => __('nav.bookings')],
        ['route' => 'reports', 'icon' => 'chart-bar', 'label' => __('nav.reports')],
    ];
    $owner = [
        ['route' => 'rooms.index', 'icon' => 'building-office', 'label' => __('nav.rooms'), 'can' => 'manage-rooms'],
        ['route' => 'users.index', 'icon' => 'users', 'label' => __('nav.users'), 'can' => 'manage-users'],
        ['route' => 'hotel-settings', 'icon' => 'cog-6-tooth', 'label' => __('nav.settings'), 'can' => 'manage-settings'],
        ['route' => 'activity-log', 'icon' => 'clock', 'label' => __('nav.activity_log'), 'can' => 'view-activity-log'],
        ['route' => 'backups.index', 'icon' => 'cloud-arrow-up', 'label' => __('nav.backups'), 'can' => 'manage-backups'],
    ];
    $visible = fn (array $items) => array_filter($items, fn ($i) => Route::has($i['route']) && (! isset($i['can']) || Gate::allows($i['can'])));
    $isCurrent = fn (string $route) => request()->routeIs(str($route)->beforeLast('.')->append('*')->value()) || request()->routeIs($route);
@endphp

<flux:sidebar.nav>
    <flux:sidebar.group :heading="__('nav.operations')" class="grid">
        @foreach ($visible($daily) as $item)
            <flux:sidebar.item :icon="$item['icon']" :href="route($item['route'])" :current="$isCurrent($item['route'])" wire:navigate>
                {{ $item['label'] }}
            </flux:sidebar.item>
        @endforeach
    </flux:sidebar.group>

    @if (count($visible($owner)))
        <flux:sidebar.group :heading="__('nav.management')" class="grid" data-test="owner-nav">
            @foreach ($visible($owner) as $item)
                <flux:sidebar.item :icon="$item['icon']" :href="route($item['route'])" :current="$isCurrent($item['route'])" wire:navigate>
                    {{ $item['label'] }}
                </flux:sidebar.item>
            @endforeach
        </flux:sidebar.group>
    @endif
</flux:sidebar.nav>
