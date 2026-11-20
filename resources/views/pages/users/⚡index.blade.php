<?php

use App\Models\User;
use App\Services\ActivityLogger;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Users')] class extends Component {
    #[Computed]
    public function users(): Collection
    {
        return User::query()->orderByDesc('is_active')->orderBy('role')->orderBy('name')->get();
    }

    /** Quick activate / deactivate from the list. */
    public function toggleActive(User $user): void
    {
        $this->authorize('update', $user);

        if ($user->is(auth()->user())) {
            Flux::toast(variant: 'danger', text: __('users.cannot_change_self'));

            return;
        }

        $before = ['is_active' => $user->is_active];
        $user->update(['is_active' => ! $user->is_active]);
        ActivityLogger::log('updated', $user, "User {$user->name}", $before, ['is_active' => $user->is_active]);

        Flux::toast(variant: 'success', text: __('users.updated'));
    }
}; ?>

<section class="w-full">
    <div class="mb-6 flex items-center justify-between gap-4">
        <flux:heading size="xl" level="1">{{ __('users.title') }}</flux:heading>
        <flux:button variant="primary" icon="plus" :href="route('users.create')" wire:navigate>
            {{ __('users.add') }}
        </flux:button>
    </div>

    <div class="grid gap-3">
        @forelse ($this->users as $user)
            <div wire:key="user-{{ $user->id }}"
                 class="grid gap-3 rounded-xl border border-zinc-200 p-4 sm:flex sm:items-center dark:border-zinc-700 {{ $user->is_active ? '' : 'opacity-60' }}">
                <div class="flex min-w-0 flex-1 items-center gap-3">
                    <flux:avatar :name="$user->name" :initials="$user->initials()" />
                    <div class="min-w-0">
                        <div class="font-medium">
                            {{ $user->name }}
                            @if ($user->is(auth()->user()))
                                <span class="text-sm font-normal text-zinc-500">({{ __('users.you') }})</span>
                            @endif
                        </div>
                        <flux:text class="truncate">{{ $user->email }}</flux:text>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <flux:badge :color="$user->isOwner() ? 'amber' : 'sky'">{{ $user->role->label() }}</flux:badge>
                    <flux:badge :color="$user->is_active ? 'green' : 'zinc'">{{ $user->is_active ? __('app.active') : __('app.inactive') }}</flux:badge>

                    <div class="ms-auto flex gap-2">
                        @unless ($user->is(auth()->user()))
                            <flux:button size="sm" wire:click="toggleActive({{ $user->id }})"
                                         wire:confirm="{{ __('app.are_you_sure') }}"
                                         data-test="toggle-active-{{ $user->id }}">
                                {{ $user->is_active ? __('users.deactivate') : __('users.activate') }}
                            </flux:button>
                        @endunless
                        <flux:button size="sm" icon="pencil-square" :href="route('users.edit', $user)" wire:navigate>
                            {{ __('app.actions.edit') }}
                        </flux:button>
                    </div>
                </div>
            </div>
        @empty
            <flux:text>{{ __('users.empty') }}</flux:text>
        @endforelse
    </div>
</section>
