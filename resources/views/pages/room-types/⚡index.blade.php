<?php

use App\Models\RoomType;
use App\Services\ActivityLogger;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Room types are short records, so add/edit happens inline on this one page. */
new #[Title('Room types')] class extends Component {
    public ?int $editingId = null;

    public string $name = '';

    public string $description = '';

    public bool $is_active = true;

    #[Computed]
    public function types(): Collection
    {
        return RoomType::query()->withCount('rooms')->orderByDesc('is_active')->orderBy('name')->get();
    }

    public function edit(RoomType $type): void
    {
        $this->editingId = $type->id;
        $this->name = $type->name;
        $this->description = (string) $type->description;
        $this->is_active = $type->is_active;
    }

    public function resetForm(): void
    {
        $this->reset('editingId', 'name', 'description', 'is_active');
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->authorize('manage-rooms');

        $data = $this->validate([
            'name' => ['required', 'string', 'max:100', 'unique:room_types,name'.($this->editingId ? ','.$this->editingId : '')],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ], [], ['name' => __('rooms.types.name'), 'description' => __('rooms.types.description')]);
        $data['description'] = blank($data['description']) ? null : $data['description'];

        if ($this->editingId) {
            $type = RoomType::query()->findOrFail($this->editingId);
            $before = $type->only(array_keys($data));
            $type->update($data);
            ActivityLogger::log('updated', $type, "Room type {$type->name}", $before, $type->only(array_keys($data)));
            Flux::toast(variant: 'success', text: __('rooms.types.updated'));
        } else {
            $type = RoomType::query()->create($data);
            ActivityLogger::log('created', $type, "Room type {$type->name}", null, $data);
            Flux::toast(variant: 'success', text: __('rooms.types.created'));
        }

        $this->resetForm();
    }
}; ?>

<section class="w-full">
    <flux:button variant="ghost" icon="arrow-left" :href="route('rooms.index')" wire:navigate class="mb-4">
        {{ __('rooms.title') }}
    </flux:button>

    <flux:heading size="xl" level="1" class="mb-6">{{ __('rooms.types.title') }}</flux:heading>

    <div class="grid gap-8 lg:grid-cols-[1fr_22rem]">
        <div class="grid content-start gap-3">
            @forelse ($this->types as $type)
                <div wire:key="type-{{ $type->id }}"
                     class="flex items-center gap-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700 {{ $type->is_active ? '' : 'opacity-60' }}">
                    <div class="min-w-0 flex-1">
                        <div class="font-medium">{{ $type->name }}</div>
                        <flux:text class="text-sm">
                            {{ __('rooms.types.rooms_count', ['count' => format_number($type->rooms_count)]) }}
                            @if ($type->description) · {{ $type->description }} @endif
                        </flux:text>
                    </div>
                    @unless ($type->is_active)
                        <flux:badge color="zinc">{{ __('app.inactive') }}</flux:badge>
                    @endunless
                    <flux:button size="sm" icon="pencil-square" wire:click="edit({{ $type->id }})">{{ __('app.actions.edit') }}</flux:button>
                </div>
            @empty
                <flux:text>{{ __('rooms.types.empty') }}</flux:text>
            @endforelse
        </div>

        <form wire:submit="save" class="grid content-start gap-5 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="lg">{{ $editingId ? __('rooms.types.edit') : __('rooms.types.add') }}</flux:heading>
            <flux:input wire:model="name" :label="__('rooms.types.name')" required />
            <flux:textarea wire:model="description" :label="__('rooms.types.description')" rows="2" />
            <flux:switch wire:model="is_active" :label="__('rooms.types.active')" />
            <div class="flex gap-2">
                <flux:button variant="primary" type="submit" data-test="save-room-type">{{ __('app.actions.save') }}</flux:button>
                @if ($editingId)
                    <flux:button type="button" wire:click="resetForm">{{ __('app.actions.cancel') }}</flux:button>
                @endif
            </div>
        </form>
    </div>
</section>
