<x-layouts::app.sidebar :title="$title ?? null">
    {{-- pb-24: room for the fixed bottom bar on phones --}}
    <flux:main class="max-lg:pb-24">
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
