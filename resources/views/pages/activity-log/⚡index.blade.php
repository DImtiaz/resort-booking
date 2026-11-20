<?php

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Owner only: who created/edited/cancelled/deleted what. */
new #[Title('Activity log')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $user = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public function mount(): void
    {
        $this->authorize('view-activity-log');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function users(): Collection
    {
        return User::query()->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function logs()
    {
        $date = fn (string $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : null;

        return ActivityLog::query()->with('user')
            ->when($this->type !== '', fn ($q) => $q->where('subject_type', $this->type))
            ->when($this->user !== '', fn ($q) => $q->where('user_id', (int) $this->user))
            ->when($date($this->from), fn ($q, $d) => $q->where('created_at', '>=', $d.' 00:00:00'))
            ->when($date($this->to), fn ($q, $d) => $q->where('created_at', '<=', $d.' 23:59:59'))
            ->latest('id')
            ->paginate(30);
    }

    /** Booking ids on this page that still exist (deleted ones get no link). One query per page. */
    #[Computed]
    public function existingBookingIds(): array
    {
        $ids = collect($this->logs->items())->pluck('booking_id')->filter()->unique();

        return \App\Models\Booking::query()->whereIn('id', $ids)->pluck('id')->all();
    }
}; ?>

<section class="w-full max-w-4xl">
    <flux:heading size="xl" level="1" class="mb-4">{{ __('activity.title') }}</flux:heading>

    <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <flux:select wire:model.live="type" size="sm">
            <flux:select.option value="">{{ __('activity.all_types') }}</flux:select.option>
            @foreach (__('activity.types') as $value => $label)
                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="user" size="sm">
            <flux:select.option value="">{{ __('activity.all_users') }}</flux:select.option>
            @foreach ($this->users as $u)
                <flux:select.option :value="$u->id">{{ $u->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <div class="min-w-0"><flux:input type="date" size="sm" wire:model.live="from" :aria-label="__('activity.from')" /></div>
        <div class="min-w-0"><flux:input type="date" size="sm" wire:model.live="to" :aria-label="__('activity.to')" /></div>
    </div>

    <div class="grid gap-2">
        @forelse ($this->logs as $log)
            <div wire:key="log-{{ $log->id }}">
                <x-activity-entry :log="$log" />
                @if ($log->booking_id && in_array($log->booking_id, $this->existingBookingIds, true))
                    <a href="{{ route('bookings.show', $log->booking_id) }}" wire:navigate class="ms-3 text-xs text-sky-700 underline dark:text-sky-300">{{ __('bookings.booking') }} →</a>
                @endif
            </div>
        @empty
            <flux:text>{{ __('activity.empty') }}</flux:text>
        @endforelse
    </div>

    <div class="mt-4">{{ $this->logs->links() }}</div>
</section>
