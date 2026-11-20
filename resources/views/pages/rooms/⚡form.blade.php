<?php

use App\Livewire\Forms\RoomForm;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\ActivityLogger;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Room')] class extends Component {
    public RoomForm $form;

    public function mount(?Room $room = null): void
    {
        if ($room?->exists) {
            $this->authorize('update', $room);
            $this->form->setRoom($room);
        } else {
            $this->authorize('create', Room::class);
            $this->form->room_type_id = RoomType::query()->where('is_active', true)->value('id');
            $this->form->sort_order = (int) Room::query()->max('sort_order') + 1;
        }
    }

    /** Active types, plus the room's current type even if it was disabled. */
    #[Computed]
    public function types(): Collection
    {
        return RoomType::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $this->form->room_type_id))
            ->orderBy('name')->get();
    }

    public function save(): void
    {
        $room = $this->form->room;
        $room ? $this->authorize('update', $room) : $this->authorize('create', Room::class);

        $data = $this->form->data();
        $fields = array_keys($data);

        if ($room) {
            $before = $room->only($fields);
            $room->update($data);
            ActivityLogger::log('updated', $room, "Room {$room->number}", $before, $room->only($fields));
            Flux::toast(variant: 'success', text: __('rooms.updated'));
        } else {
            $room = Room::query()->create($data);
            ActivityLogger::log('created', $room, "Room {$room->number}", null, $room->only($fields));
            Flux::toast(variant: 'success', text: __('rooms.created'));
        }

        $this->redirectRoute('rooms.index', navigate: true);
    }
}; ?>

<section class="w-full max-w-lg">
    <flux:button variant="ghost" icon="arrow-left" :href="route('rooms.index')" wire:navigate class="mb-4">
        {{ __('app.actions.back') }}
    </flux:button>

    <flux:heading size="xl" level="1" class="mb-6">{{ $form->room ? __('rooms.edit') : __('rooms.add') }}</flux:heading>

    <form wire:submit="save" class="space-y-6">
        <flux:input wire:model="form.number" :label="__('rooms.number')" required autofocus />

        <flux:select wire:model="form.room_type_id" :label="__('rooms.type')">
            @foreach ($this->types as $type)
                <flux:select.option :value="$type->id">{{ $type->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:input wire:model="form.capacity" :label="__('rooms.capacity')" type="number" inputmode="numeric" min="1" required />

        <div class="grid gap-6 sm:grid-cols-2">
            <flux:input wire:model="form.general_rent" :label="__('rooms.general_rent')" type="number" inputmode="numeric" min="0" step="1" required />
            <flux:input wire:model="form.weekend_rent" :label="__('rooms.weekend_rent')" type="number" inputmode="numeric" min="0" step="1" required />
        </div>

        <flux:input wire:model="form.sort_order" :label="__('rooms.sort_order')" :description="__('rooms.sort_order_hint')" type="number" inputmode="numeric" min="0" />

        <flux:textarea wire:model="form.notes" :label="__('rooms.notes')" rows="2" />

        <flux:switch wire:model="form.is_active" :label="__('rooms.active')" />

        <div class="flex gap-3">
            <flux:button variant="primary" type="submit" data-test="save-room">{{ __('app.actions.save') }}</flux:button>
            <flux:button :href="route('rooms.index')" wire:navigate>{{ __('app.actions.cancel') }}</flux:button>
        </div>
    </form>
</section>
