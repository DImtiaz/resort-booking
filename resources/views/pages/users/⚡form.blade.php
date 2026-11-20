<?php

use App\Enums\Role;
use App\Livewire\Forms\UserForm;
use App\Models\User;
use App\Services\ActivityLogger;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('User')] class extends Component {
    public UserForm $form;

    public function mount(?User $user = null): void
    {
        if ($user?->exists) {
            $this->authorize('update', $user);
            $this->form->setUser($user);
        } else {
            $this->authorize('create', User::class);
        }
    }

    public function save(): void
    {
        $user = $this->form->user;
        $user ? $this->authorize('update', $user) : $this->authorize('create', User::class);

        $data = $this->form->data();

        if ($user) {
            $this->guardOwnerAccounts($user, $data);
            if ($this->getErrorBag()->isNotEmpty()) {
                return;
            }

            $before = $user->only(['name', 'email', 'locale', 'is_active']) + ['role' => $user->role->value];
            $user->update($data);
            $after = $user->only(['name', 'email', 'locale', 'is_active']) + ['role' => $user->role->value];
            if (isset($data['password'])) {
                $after['password'] = '(changed)';
            }
            ActivityLogger::log('updated', $user, "User {$user->name}", $before, $after);
            Flux::toast(variant: 'success', text: __('users.updated'));
        } else {
            $user = User::query()->create($data + ['email_verified_at' => now()]);
            ActivityLogger::log('created', $user, "User {$user->name}", null, $user->only(['name', 'email', 'locale', 'is_active']) + ['role' => $user->role->value]);
            Flux::toast(variant: 'success', text: __('users.created'));
        }

        $this->redirectRoute('users.index', navigate: true);
    }

    /**
     * Protect against locking everyone out: you can't remove your own owner role or deactivate yourself.
     * (Only an active owner can reach this page, so another active owner always remains.)
     */
    private function guardOwnerAccounts(User $user, array $data): void
    {
        $losesOwner = $data['role'] !== Role::Owner->value || ! $data['is_active'];

        if ($user->is(auth()->user()) && $losesOwner) {
            $this->addError('form.role', __('users.cannot_change_self'));
        }
    }
}; ?>

<section class="w-full max-w-lg">
    <flux:button variant="ghost" icon="arrow-left" :href="route('users.index')" wire:navigate class="mb-4">
        {{ __('app.actions.back') }}
    </flux:button>

    <flux:heading size="xl" level="1" class="mb-6">
        {{ $form->user ? __('users.edit') : __('users.add') }}
    </flux:heading>

    <form wire:submit="save" class="space-y-6">
        <flux:input wire:model="form.name" :label="__('users.name')" required autofocus />
        <flux:input wire:model="form.email" :label="__('users.email')" type="email" required autocomplete="off" />

        <flux:select wire:model="form.role" :label="__('users.role')">
            @foreach (Role::options() as $value => $label)
                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model="form.locale" :label="__('users.language')">
            @foreach (__('app.languages') as $value => $label)
                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:input wire:model="form.password" :label="__('users.password')" type="password" viewable autocomplete="new-password"
                    :description="$form->user ? __('users.password_hint') : null" />

        <flux:switch wire:model="form.is_active" :label="__('users.active')" />

        <div class="flex gap-3">
            <flux:button variant="primary" type="submit" class="flex-1 sm:flex-none" data-test="save-user">
                {{ __('app.actions.save') }}
            </flux:button>
            <flux:button :href="route('users.index')" wire:navigate>{{ __('app.actions.cancel') }}</flux:button>
        </div>
    </form>
</section>
