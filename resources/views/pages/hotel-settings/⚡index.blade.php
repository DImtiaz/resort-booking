<?php

use App\Models\Setting;
use App\Services\ActivityLogger;
use App\Services\ImageService;
use Flux\Flux;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Hotel settings')] class extends Component {
    use WithFileUploads;

    public const FIELDS = ['hotel_name', 'hotel_address', 'hotel_phone', 'weekend_days', 'currency_symbol', 'receipt_footer'];

    public string $hotel_name = '';

    public string $hotel_address = '';

    public string $hotel_phone = '';

    /** @var list<int|string> ISO day numbers */
    public array $weekend_days = [];

    public string $currency_symbol = '';

    public string $receipt_footer = '';

    public $logo = null;

    public ?string $currentLogo = null;

    public function mount(): void
    {
        $this->authorize('manage-settings');

        foreach (self::FIELDS as $field) {
            $this->{$field} = $field === 'weekend_days' ? Setting::weekendDays() : (string) Setting::get($field);
        }
        $this->currentLogo = Setting::get('hotel_logo');
    }

    public function save(ImageService $images): void
    {
        $this->authorize('manage-settings');

        $data = $this->validate([
            'hotel_name' => ['required', 'string', 'max:150'],
            'hotel_address' => ['nullable', 'string', 'max:300'],
            'hotel_phone' => ['nullable', 'string', 'max:100'],
            'weekend_days' => ['array'],
            'weekend_days.*' => ['integer', 'between:1,7'],
            'currency_symbol' => ['required', 'string', 'max:10'],
            'receipt_footer' => ['nullable', 'string', 'max:1000'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ], [], collect(self::FIELDS)->mapWithKeys(fn ($f) => [$f => __("hotel.{$f}")])->put('logo', __('hotel.logo'))->all());

        $data['weekend_days'] = collect($data['weekend_days'])->map(fn ($d) => (int) $d)->unique()->sort()->values()->all();

        $before = collect(self::FIELDS)->mapWithKeys(fn ($f) => [$f => Setting::get($f)])->all();
        foreach (self::FIELDS as $field) {
            Setting::set($field, $data[$field] ?? '');
        }
        $after = collect(self::FIELDS)->mapWithKeys(fn ($f) => [$f => Setting::get($f)])->all();

        if ($this->logo) {
            $this->replaceLogo($images->storeAsPng($this->logo, 'settings'));
            $after['hotel_logo'] = '(new logo)';
            $before['hotel_logo'] = $this->currentLogo;
            $this->logo = null;
        }

        ActivityLogger::log('updated', new Setting(['key' => 'hotel']), 'Hotel settings', $before, $after);
        Flux::toast(variant: 'success', text: __('hotel.saved'));
    }

    public function removeLogo(): void
    {
        $this->authorize('manage-settings');
        $this->replaceLogo(null);
        ActivityLogger::log('updated', new Setting(['key' => 'hotel']), 'Hotel settings', ['hotel_logo' => 'logo'], ['hotel_logo' => null]);
    }

    private function replaceLogo(?string $newPath): void
    {
        if ($this->currentLogo) {
            Storage::disk('local')->delete($this->currentLogo);
        }
        Setting::set('hotel_logo', $newPath);
        $this->currentLogo = $newPath;
    }
}; ?>

<section class="w-full max-w-2xl">
    <flux:heading size="xl" level="1" class="mb-6">{{ __('hotel.title') }}</flux:heading>

    <form wire:submit="save" class="space-y-6">
        <flux:input wire:model="hotel_name" :label="__('hotel.hotel_name')" required />
        <flux:textarea wire:model="hotel_address" :label="__('hotel.hotel_address')" rows="2" />
        <flux:input wire:model="hotel_phone" :label="__('hotel.hotel_phone')" type="tel" />

        <flux:field>
            <flux:label>{{ __('hotel.logo') }}</flux:label>
            <flux:description>{{ __('hotel.logo_hint') }}</flux:description>
            <div class="flex flex-wrap items-center gap-4">
                @if ($logo && $logo->isPreviewable())
                    <img src="{{ $logo->temporaryUrl() }}" alt="" class="h-16 rounded border border-zinc-200 bg-white p-1">
                @elseif ($currentLogo)
                    <img src="{{ route('hotel-logo') }}?v={{ md5($currentLogo) }}" alt="" class="h-16 rounded border border-zinc-200 bg-white p-1" data-test="current-logo">
                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeLogo" wire:confirm="{{ __('app.are_you_sure') }}">
                        {{ __('hotel.remove_logo') }}
                    </flux:button>
                @endif
                <input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" class="text-sm">
            </div>
            <flux:error name="logo" />
        </flux:field>

        <flux:field>
            <flux:label>{{ __('hotel.weekend_days') }}</flux:label>
            <flux:description>{{ __('hotel.weekend_days_hint') }}</flux:description>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach (__('hotel.days') as $iso => $dayName)
                    <label class="flex min-h-11 items-center gap-2 rounded-lg border border-zinc-200 px-3 dark:border-zinc-700">
                        <input type="checkbox" wire:model="weekend_days" value="{{ $iso }}" class="size-4">
                        <span>{{ $dayName }}</span>
                    </label>
                @endforeach
            </div>
            <flux:error name="weekend_days" />
        </flux:field>

        <flux:input wire:model="currency_symbol" :label="__('hotel.currency_symbol')" class="max-w-32" required />
        <flux:textarea wire:model="receipt_footer" :label="__('hotel.receipt_footer')" :description="__('hotel.receipt_footer_hint')" rows="3" />

        <flux:button variant="primary" type="submit" data-test="save-settings">{{ __('app.actions.save') }}</flux:button>
    </form>
</section>
