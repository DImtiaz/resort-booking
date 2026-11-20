<?php

use App\Services\BackupService;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Owner only: make a backup now, see the list (uploaded or pending), download. */
new #[Title('Backups')] class extends Component {
    public function mount(): void
    {
        $this->authorize('manage-backups');
    }

    #[Computed]
    public function backups(): Collection
    {
        return app(BackupService::class)->list();
    }

    public function backupNow(BackupService $service): void
    {
        $this->authorize('manage-backups');

        try {
            $service->create();
        } catch (Throwable $e) {
            report($e);
            Flux::toast(variant: 'danger', text: __('backups.failed', ['error' => $e->getMessage()]), duration: 10000);

            return;
        }

        Flux::toast(variant: 'success', text: __('backups.created'));
        $this->upload($service);
    }

    public function upload(BackupService $service): void
    {
        $this->authorize('manage-backups');
        $result = $service->uploadPending();

        match ($result['status']) {
            'done' => count($result['uploaded']) ? Flux::toast(variant: 'success', text: __('backups.upload_done')) : null,
            'offline' => Flux::toast(text: __('backups.upload_offline'), duration: 8000),
            'disabled' => null,
            'failed' => Flux::toast(variant: 'warning', text: __('backups.upload_failed', ['error' => str($result['error'] ?? '')->limit(160)]), duration: 10000),
        };
        unset($this->backups);
    }
}; ?>

<section class="w-full max-w-3xl">
    <div class="mb-2 flex flex-wrap items-center justify-between gap-3">
        <flux:heading size="xl" level="1">{{ __('backups.title') }}</flux:heading>
        <flux:button variant="primary" icon="cloud-arrow-up" wire:click="backupNow" wire:loading.attr="disabled" data-test="backup-now">
            <span wire:loading.remove wire:target="backupNow">{{ __('backups.now') }}</span>
            <span wire:loading wire:target="backupNow">{{ __('backups.running') }}</span>
        </flux:button>
    </div>
    <flux:text class="mb-4">{{ __('backups.info', ['keep' => format_number(config('backup.keep'))]) }}</flux:text>

    @if (blank(config('backup.rclone_remote')))
        <flux:callout icon="information-circle" color="amber" class="mb-4">{{ __('backups.upload_disabled') }}</flux:callout>
    @elseif ($this->backups->where('uploaded', false)->isNotEmpty())
        <flux:button size="sm" icon="arrow-up-tray" wire:click="upload" class="mb-4" data-test="upload-pending">{{ __('backups.upload_pending') }}</flux:button>
    @endif

    <div class="grid gap-2">
        @forelse ($this->backups as $backup)
            <div wire:key="bk-{{ $backup['name'] }}" class="flex flex-wrap items-center gap-3 rounded-xl border border-zinc-200 p-3 text-sm dark:border-zinc-700">
                <div class="min-w-0 flex-1">
                    <div class="font-medium">{{ format_date($backup['created_at']) }} {{ \App\Support\Format::digits($backup['created_at']->format('H:i')) }}</div>
                    <div class="truncate text-xs text-zinc-500">{{ $backup['name'] }} · {{ format_number(max(1, round($backup['size'] / 1024))) }} KB</div>
                </div>
                <flux:badge size="sm" :color="$backup['uploaded'] ? 'green' : 'amber'">
                    {{ __('backups.drive') }}: {{ $backup['uploaded'] ? __('backups.uploaded') : __('backups.pending') }}
                </flux:badge>
                <flux:button size="sm" icon="arrow-down-tray" :href="route('backups.download', $backup['name'])">{{ __('backups.download') }}</flux:button>
            </div>
        @empty
            <flux:text>{{ __('backups.empty') }}</flux:text>
        @endforelse
    </div>
</section>
