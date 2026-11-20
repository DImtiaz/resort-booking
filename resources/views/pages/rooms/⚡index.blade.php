<?php

use App\Models\Room;
use App\Models\RoomType;
use App\Services\ActivityLogger;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Rooms')] class extends Component {
    /** Rooms grouped by type name, in display order. */
    #[Computed]
    public function groups(): Collection
    {
        return Room::query()->with('roomType')->ordered()->get()
            ->groupBy(fn (Room $room) => $room->roomType->name);
    }

    #[Computed]
    public function hasTypes(): bool
    {
        return RoomType::query()->exists();
    }

    public function toggleActive(Room $room): void
    {
        $this->authorize('update', $room);

        $room->update(['is_active' => ! $room->is_active]);
        ActivityLogger::log('updated', $room, "Room {$room->number}", ['is_active' => ! $room->is_active], ['is_active' => $room->is_active]);

        Flux::toast(variant: 'success', text: __('rooms.updated'));
    }
}; ?>

<section class="w-full">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <flux:heading size="xl" level="1">{{ __('rooms.title') }}</flux:heading>
        <div class="flex gap-2">
            <flux:button icon="tag" :href="route('room-types.index')" wire:navigate>{{ __('rooms.types.title') }}</flux:button>
            @if ($this->hasTypes)
                <flux:button variant="primary" icon="plus" :href="route('rooms.create')" wire:navigate>{{ __('rooms.add') }}</flux:button>
            @endif
        </div>
    </div>

    @unless ($this->hasTypes)
        <flux:callout icon="information-circle" class="mb-4">{{ __('rooms.no_types') }}</flux:callout>
    @endunless

    @forelse ($this->groups as $typeName => $rooms)
        <flux:heading size="lg" class="mb-3 mt-6 first:mt-0">{{ $typeName }}</flux:heading>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($rooms as $room)
                <div wire:key="room-{{ $room->id }}"
                     class="grid gap-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700 {{ $room->is_active ? '' : 'opacity-60' }}">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="text-lg font-semibold">{{ $room->number }}</div>
                            <flux:text>{{ __('rooms.persons', ['count' => format_number($room->capacity)]) }}</flux:text>
                        </div>
                        @unless ($room->is_active)
                            <flux:badge color="zinc">{{ __('rooms.disabled') }}</flux:badge>
                        @endunless
                    </div>

                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <div class="text-zinc-500">{{ __('rooms.per_night') }}</div>
                            <div class="font-medium">{{ format_money($room->general_rent) }}</div>
                        </div>
                        <div>
                            <div class="text-zinc-500">{{ __('rooms.weekend') }}</div>
                            <div class="font-medium">{{ format_money($room->weekend_rent) }}</div>
                        </div>
                    </div>

                    @if ($room->notes)
                        <flux:text class="text-sm">{{ $room->notes }}</flux:text>
                    @endif

                    <div class="flex justify-end gap-2">
                        <flux:button size="sm" wire:click="toggleActive({{ $room->id }})" wire:confirm="{{ __('app.are_you_sure') }}"
                                     data-test="toggle-room-{{ $room->id }}">
                            {{ $room->is_active ? __('rooms.disable') : __('rooms.enable') }}
                        </flux:button>
                        <flux:button size="sm" icon="pencil-square" :href="route('rooms.edit', $room)" wire:navigate>
                            {{ __('app.actions.edit') }}
                        </flux:button>
                    </div>
                </div>
            @endforeach
        </div>
    @empty
        <flux:text>{{ __('rooms.empty') }}</flux:text>
    @endforelse
</section>
