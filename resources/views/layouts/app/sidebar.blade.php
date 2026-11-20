<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="max-lg:pb-24 border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            @include('partials.nav-items')

            <flux:spacer />

            <x-language-switcher class="px-2" />

            <x-desktop-user-menu :name="auth()->user()->name" />

        </flux:sidebar>

        {{-- Mobile top bar: hotel name only; navigation is the bottom bar --}}
        <flux:header class="lg:hidden">
            <x-app-logo href="{{ route('dashboard') }}" wire:navigate />
        </flux:header>

        {{ $slot }}

        @include('partials.mobile-bottom-nav')

        @persist('toast')
            <flux:toast.group position="top end">
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
