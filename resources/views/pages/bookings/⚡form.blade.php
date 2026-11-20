<?php

use App\Enums\BookingSource;
use App\Exceptions\BookingConflictException;
use App\Livewire\Forms\BookingForm;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Room;
use App\Services\BookingService;
use App\Services\RentCalculator;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Create / edit a booking. Designed for taking a booking during a phone call:
 * dates → tap free rooms → phone (auto-fills returning guests) → name → save.
 */
new #[Title('Booking')] class extends Component {
    use WithFileUploads;

    public BookingForm $form;

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $photos = [];

    /**
     * Prefill from the availability screen:
     *   /bookings/create?room=3&date=2026-12-05            (calendar cell)
     *   /bookings/create?room=3,5&date=2026-12-05&to=2026-12-08   (free-rooms search)
     */
    #[Url(as: 'room', except: '')]
    public string $prefillRoom = '';

    #[Url(as: 'date', except: '')]
    public string $prefillDate = '';

    #[Url(as: 'to', except: '')]
    public string $prefillTo = '';

    public function mount(?Booking $booking = null): void
    {
        if ($booking?->exists) {
            $this->authorize('update', $booking);
            $this->form->setBooking($booking);

            return;
        }

        $this->authorize('create', Booking::class);

        $checkIn = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $this->prefillDate), null, false) ?? CarbonImmutable::today();
        $checkOut = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $this->prefillTo), null, false);
        $this->form->check_in = $checkIn->toDateString();
        $this->form->check_out = ($checkOut && $checkOut->gt($checkIn) ? $checkOut : $checkIn->addDay())->toDateString();

        $roomIds = array_filter(array_map('intval', explode(',', $this->prefillRoom)));
        foreach (Room::query()->active()->whereIn('id', $roomIds)->ordered()->pluck('id') as $roomId) {
            $this->toggleRoom($roomId);
        }
    }

    // --- Dates -----------------------------------------------------------------------------------

    public function setNights(int $nights): void
    {
        $in = $this->checkInDate();
        if ($in) {
            $this->form->check_out = $in->addDays(max(1, $nights))->toDateString();
        }
    }

    /** Nights before the check-in date changes, so moving check-in keeps the length of stay. */
    private int $keepNights = 1;

    public function updatingFormCheckIn(): void
    {
        $this->keepNights = max(1, $this->calculateNights());
    }

    public function updatedFormCheckIn(): void
    {
        $in = $this->checkInDate();
        if ($in) {
            $this->form->check_out = $in->addDays($this->keepNights)->toDateString();
        }
    }

    private function checkInDate(): ?CarbonImmutable
    {
        return rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $this->form->check_in), null, false);
    }

    private function checkOutDate(): ?CarbonImmutable
    {
        return rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $this->form->check_out), null, false);
    }

    #[Computed]
    public function nightCount(): int
    {
        return $this->calculateNights();
    }

    private function calculateNights(): int
    {
        $in = $this->checkInDate();
        $out = $this->checkOutDate();

        return ($in && $out && $out->gt($in)) ? (int) $in->diffInDays($out) : 0;
    }

    #[Computed]
    public function chosenGuestBookings(): int
    {
        return $this->form->guest_id ? Booking::query()->where('guest_id', $this->form->guest_id)->count() : 0;
    }

    // --- Rooms -----------------------------------------------------------------------------------

    /** Every bookable room with a "booked" flag for the chosen dates. */
    #[Computed]
    public function roomOptions(): Collection
    {
        $current = collect($this->form->rooms)->pluck('room_id')->all();
        $booked = $this->nightCount > 0
            ? app(BookingService::class)->bookedRoomIds($this->form->check_in, $this->form->check_out, $this->form->booking)
            : [];

        return Room::query()->with('roomType')
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $current))
            ->ordered()->get()
            ->map(fn (Room $room) => (object) [
                'room' => $room,
                'booked' => in_array($room->id, $booked, true),
                'selected' => in_array($room->id, $current, true),
            ]);
    }

    public function toggleRoom(int $roomId): void
    {
        $index = collect($this->form->rooms)->search(fn ($r) => (int) $r['room_id'] === $roomId);

        if ($index !== false) {
            unset($this->form->rooms[$index]);
            $this->form->rooms = array_values($this->form->rooms);
        } else {
            $this->form->rooms[] = ['room_id' => $roomId, 'rent_mode' => RentCalculator::MODE_AUTO, 'amount' => ''];
        }
        $this->resetErrorBag('form.rooms');
    }

    /**
     * Per selected room: the nights with rents for the current dates and rent choice.
     *
     * @return list<object{room: Room, index: int, nights: array, total: int}>
     */
    #[Computed]
    public function pricing(): array
    {
        if ($this->nightCount === 0) {
            return [];
        }
        $calc = app(RentCalculator::class);
        $rooms = Room::query()->whereIn('id', collect($this->form->rooms)->pluck('room_id'))->get()->keyBy('id');

        $out = [];
        foreach ($this->form->rooms as $i => $request) {
            $room = $rooms[(int) $request['room_id']] ?? null;
            if (! $room) {
                continue;
            }
            $amount = is_numeric($request['amount']) ? (int) $request['amount'] : 0;
            $mode = $request['rent_mode'] !== RentCalculator::MODE_AUTO && $request['amount'] === '' ? RentCalculator::MODE_AUTO : $request['rent_mode'];
            $nights = $calc->forMode($room, $this->form->check_in, $this->form->check_out, $mode, $amount);
            $out[] = (object) ['room' => $room, 'index' => $i, 'nights' => $nights, 'total' => RentCalculator::sum($nights)];
        }

        return $out;
    }

    #[Computed]
    public function grandTotal(): int
    {
        return array_sum(array_column($this->pricing, 'total'));
    }

    #[Computed]
    public function capacity(): int
    {
        return (int) Room::query()->whereIn('id', collect($this->form->rooms)->pluck('room_id'))->sum('capacity');
    }

    // --- Guest -----------------------------------------------------------------------------------

    /** Returning guests whose phone contains what has been typed (from 4 digits). */
    #[Computed]
    public function guestMatches(): Collection
    {
        $digits = Guest::normalizePhone($this->form->guest_phone);
        if (strlen($digits) < 4 || $this->form->guest_id) {
            return collect();
        }

        return Guest::query()->where('phone', 'like', "%{$digits}%")
            ->withCount('bookings')->orderByDesc('updated_at')->limit(5)->get();
    }

    public function updatedFormGuestPhone(): void
    {
        // Typing a different number un-links the previously chosen guest.
        if ($this->form->guest_id && Guest::query()->whereKey($this->form->guest_id)->value('phone') !== Guest::normalizePhone($this->form->guest_phone)) {
            $this->form->guest_id = null;
        }
    }

    public function useGuest(int $guestId): void
    {
        $guest = Guest::query()->findOrFail($guestId);
        $this->form->guest_id = $guest->id;
        $this->form->guest_phone = $guest->phone;
        $this->form->guest_name = $guest->name;
        $this->form->guest_address = (string) $guest->address;
        $this->form->guest_id_number = (string) $guest->id_number;
    }

    public function newGuest(): void
    {
        $this->form->guest_id = null;
    }

    // --- Persons & photos ------------------------------------------------------------------------

    public function addPerson(): void
    {
        $this->form->persons[] = ['name' => '', 'age' => '', 'id_number' => ''];
    }

    public function removePerson(int $index): void
    {
        unset($this->form->persons[$index]);
        $this->form->persons = array_values($this->form->persons);
    }

    public function removeUpload(int $index): void
    {
        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
    }

    // --- Save ------------------------------------------------------------------------------------

    public function save(BookingService $service): void
    {
        $booking = $this->form->booking;
        $booking ? $this->authorize('update', $booking) : $this->authorize('create', Booking::class);

        $data = $this->form->data();
        $this->validate(['photos' => ['array', 'max:10'], 'photos.*' => ['image', 'max:12288']], [], ['photos.*' => __('bookings.photos')]);

        try {
            $booking = $booking
                ? $service->update($booking, $data, auth()->user())
                : $service->create($data, auth()->user());
        } catch (BookingConflictException $e) {
            $this->addError('form.rooms', $e->getMessage());
            unset($this->roomOptions);

            return;
        }

        $service->addPhotos($booking, $this->photos, auth()->user());

        Flux::toast(variant: 'success', text: $this->form->booking ? __('bookings.updated') : __('bookings.created', ['no' => $booking->booking_no]));
        $this->redirectRoute('bookings.show', $booking, navigate: true);
    }
}; ?>

<section class="w-full max-w-3xl">
    <flux:heading size="xl" level="1" class="mb-1">
        {{ $form->booking ? __('bookings.edit').' '.$form->booking->booking_no : __('bookings.new') }}
    </flux:heading>

    <form wire:submit="save" class="mt-6 grid gap-8">
        {{-- 1. Dates --}}
        <div class="grid gap-3">
            <flux:heading size="lg">{{ __('bookings.dates') }}</flux:heading>
            <div class="grid grid-cols-2 gap-3">
                <div class="min-w-0"><flux:input type="date" wire:model.live="form.check_in" :label="__('bookings.check_in')" required data-test="check-in" /></div>
                <div class="min-w-0"><flux:input type="date" wire:model.live="form.check_out" :label="__('bookings.check_out')" required :min="$form->check_in" data-test="check-out" /></div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @foreach ([1, 2, 3, 4, 5, 7] as $n)
                    <button type="button" wire:click="setNights({{ $n }})"
                            @class(['min-h-11 min-w-11 rounded-lg border px-3 text-sm',
                                    'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900' => $this->nightCount === $n,
                                    'border-zinc-200 dark:border-zinc-700' => $this->nightCount !== $n])>
                        {{ format_number($n) }}
                    </button>
                @endforeach
                <span class="text-sm text-zinc-600 dark:text-zinc-300" data-test="night-count">
                    {{ trans_choice('bookings.nights_count', $this->nightCount, ['count' => format_number($this->nightCount)]) }}
                </span>
            </div>
        </div>

        {{-- 2. Rooms --}}
        <div class="grid gap-3">
            <flux:heading size="lg">{{ __('bookings.rooms') }}</flux:heading>
            <flux:text class="-mt-2">{{ __('bookings.pick_rooms') }}</flux:text>

            @if ($this->roomOptions->isEmpty())
                <flux:callout icon="exclamation-triangle" color="amber">{{ __('bookings.no_rooms') }}</flux:callout>
            @endif

            <div class="grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-5">
                @foreach ($this->roomOptions as $opt)
                    <button type="button" wire:key="room-opt-{{ $opt->room->id }}"
                            wire:click="toggleRoom({{ $opt->room->id }})"
                            @disabled($opt->booked && ! $opt->selected)
                            data-test="room-option-{{ $opt->room->id }}"
                            @class([
                                'flex min-h-16 flex-col items-start rounded-xl border p-2 text-start transition',
                                'border-emerald-600 bg-emerald-50 ring-2 ring-emerald-600 dark:bg-emerald-950' => $opt->selected && ! $opt->booked,
                                'border-red-500 bg-red-50 ring-2 ring-red-500 dark:bg-red-950' => $opt->selected && $opt->booked,
                                'cursor-not-allowed border-zinc-200 bg-zinc-100 text-zinc-400 line-through dark:border-zinc-700 dark:bg-zinc-800' => $opt->booked && ! $opt->selected,
                                'border-zinc-200 hover:border-zinc-400 dark:border-zinc-700' => ! $opt->booked && ! $opt->selected,
                            ])>
                        <span class="font-semibold">{{ $opt->room->number }}</span>
                        <span class="text-xs">{{ $opt->room->roomType->name }}</span>
                        <span class="text-xs">
                            {{ $opt->booked ? __('bookings.room_booked') : format_money($opt->room->general_rent) }}
                        </span>
                    </button>
                @endforeach
            </div>
            <flux:error name="form.rooms" />

            {{-- Rent per selected room --}}
            @foreach ($this->pricing as $p)
                <div wire:key="pricing-{{ $p->room->id }}" class="grid gap-3 rounded-xl border border-zinc-200 p-3 dark:border-zinc-700">
                    <div class="flex items-center justify-between">
                        <span class="font-semibold">{{ $p->room->number }} · {{ $p->room->roomType->name }}</span>
                        <span class="font-semibold" data-test="room-total-{{ $p->room->id }}">{{ format_money($p->total) }}</span>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <flux:select wire:model.live="form.rooms.{{ $p->index }}.rent_mode" :label="__('bookings.rent_mode')">
                            @foreach (__('bookings.rent_modes') as $mode => $label)
                                <flux:select.option :value="$mode">{{ $label }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        @if ($form->rooms[$p->index]['rent_mode'] !== 'auto')
                            <flux:input type="number" inputmode="numeric" min="0" step="1"
                                        wire:model.live.debounce.400ms="form.rooms.{{ $p->index }}.amount"
                                        :label="$form->rooms[$p->index]['rent_mode'] === 'total' ? __('bookings.amount_total') : __('bookings.amount_per_night')" />
                        @endif
                    </div>
                    <flux:error name="form.rooms.{{ $p->index }}.amount" />

                    <div class="flex flex-wrap gap-1 text-xs">
                        @foreach ($p->nights as $night)
                            <span @class(['rounded px-2 py-1', 'bg-amber-100 text-amber-900 dark:bg-amber-900 dark:text-amber-100' => $night['is_weekend'], 'bg-zinc-100 dark:bg-zinc-800' => ! $night['is_weekend']])>
                                {{ \App\Support\Format::weekday($night['date']) }} {{ format_date($night['date']) }}: {{ format_money($night['rent']) }}
                            </span>
                        @endforeach
                    </div>
                </div>
            @endforeach

            @if (count($this->pricing))
                <div class="flex items-center justify-between rounded-xl bg-zinc-900 px-4 py-3 text-white dark:bg-white dark:text-zinc-900">
                    <span>{{ __('bookings.total') }}</span>
                    <span class="text-lg font-bold" data-test="grand-total">{{ format_money($this->grandTotal) }}</span>
                </div>
            @endif
        </div>

        {{-- 3. Guest --}}
        <div class="grid gap-3">
            <flux:heading size="lg">{{ __('bookings.guest') }}</flux:heading>

            <div class="grid gap-2">
                <flux:input type="tel" inputmode="tel" wire:model.live.debounce.300ms="form.guest_phone"
                            :label="__('bookings.phone')" :description="__('bookings.phone_hint')" required autocomplete="off" data-test="guest-phone" />

                @foreach ($this->guestMatches as $match)
                    <button type="button" wire:key="guest-{{ $match->id }}" wire:click="useGuest({{ $match->id }})"
                            class="flex min-h-12 items-center justify-between gap-3 rounded-lg border border-sky-300 bg-sky-50 px-3 py-2 text-start dark:border-sky-700 dark:bg-sky-950"
                            data-test="guest-match-{{ $match->id }}">
                        <span>
                            <span class="font-medium">{{ $match->name }}</span> · {{ $match->phone }}
                            <span class="block text-xs text-zinc-600 dark:text-zinc-300">{{ trans_choice('bookings.returning_guest', $match->bookings_count, ['count' => format_number($match->bookings_count)]) }}</span>
                        </span>
                        <span class="text-sm font-semibold">{{ __('bookings.use_guest') }}</span>
                    </button>
                @endforeach

                @if ($form->guest_id)
                    <div class="flex items-center gap-2 text-sm text-sky-700 dark:text-sky-300">
                        <flux:icon name="check-circle" class="size-5" />
                        {{ trans_choice('bookings.returning_guest', $this->chosenGuestBookings, ['count' => format_number($this->chosenGuestBookings)]) }}
                        <button type="button" wire:click="newGuest" class="underline">{{ __('bookings.new_guest') }}</button>
                    </div>
                @endif
            </div>

            <flux:input wire:model="form.guest_name" :label="__('bookings.name')" required data-test="guest-name" />
            <div class="grid gap-3 sm:grid-cols-2">
                <flux:input wire:model="form.guest_address" :label="__('bookings.address')" />
                <flux:input wire:model="form.guest_id_number" :label="__('bookings.id_number')" />
            </div>
        </div>

        {{-- 4. Party & source --}}
        <div class="grid gap-3">
            <div class="grid grid-cols-2 gap-3">
                <flux:input type="number" inputmode="numeric" min="1" wire:model.live.debounce.400ms="form.adults" :label="__('bookings.adults')" required />
                <flux:input type="number" inputmode="numeric" min="0" wire:model.live.debounce.400ms="form.children" :label="__('bookings.children')" />
            </div>
            @if ($this->capacity > 0 && ((int) $form->adults + (int) $form->children) > $this->capacity)
                <flux:callout icon="exclamation-triangle" color="amber" data-test="capacity-warning">
                    {{ __('bookings.capacity_warning', ['guests' => format_number((int) $form->adults + (int) $form->children), 'capacity' => format_number($this->capacity)]) }}
                </flux:callout>
            @endif

            <flux:radio.group wire:model="form.source" :label="__('bookings.source')" variant="segmented">
                @foreach (BookingSource::options() as $value => $label)
                    <flux:radio :value="$value" :label="$label" />
                @endforeach
            </flux:radio.group>

            <flux:textarea wire:model="form.notes" :label="__('bookings.notes')" rows="2" />
        </div>

        {{-- 5. Optional details --}}
        <details class="rounded-xl border border-zinc-200 p-3 dark:border-zinc-700" @if (count($form->persons)) open @endif>
            <summary class="min-h-10 cursor-pointer content-center font-medium">{{ __('bookings.persons') }} ({{ format_number(count($form->persons)) }})</summary>
            <flux:text class="my-2">{{ __('bookings.persons_hint') }}</flux:text>
            <div class="grid gap-3">
                @foreach ($form->persons as $i => $person)
                    <div wire:key="person-{{ $i }}" class="grid grid-cols-[1fr_5rem_auto] items-end gap-2 sm:grid-cols-[1fr_5rem_10rem_auto]">
                        <flux:input wire:model="form.persons.{{ $i }}.name" :label="__('bookings.person_name')" />
                        <flux:input type="number" inputmode="numeric" wire:model="form.persons.{{ $i }}.age" :label="__('bookings.person_age')" />
                        <flux:input wire:model="form.persons.{{ $i }}.id_number" :label="__('bookings.person_id')" class="max-sm:col-span-2 max-sm:row-start-2" />
                        <flux:button type="button" variant="ghost" icon="x-mark" wire:click="removePerson({{ $i }})" aria-label="{{ __('app.actions.delete') }}" />
                    </div>
                @endforeach
                <flux:button type="button" icon="plus" wire:click="addPerson" class="justify-self-start">{{ __('bookings.add_person') }}</flux:button>
            </div>
        </details>

        <details class="rounded-xl border border-zinc-200 p-3 dark:border-zinc-700" @if (count($photos)) open @endif>
            <summary class="min-h-10 cursor-pointer content-center font-medium">{{ __('bookings.photos') }}</summary>
            <flux:text class="my-2">{{ __('bookings.photos_hint') }}</flux:text>
            <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-zinc-300 px-4 dark:border-zinc-600">
                <flux:icon name="camera" class="size-5" />
                <span>{{ __('bookings.take_photo') }}</span>
                <input type="file" wire:model="photos" accept="image/*" capture="environment" multiple class="sr-only" data-test="photo-input">
            </label>
            <div wire:loading wire:target="photos" class="ms-2 text-sm">…</div>
            <flux:error name="photos.*" />
            @if (count($photos))
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach ($photos as $i => $photo)
                        <div wire:key="upload-{{ $i }}" class="relative">
                            @if ($photo->isPreviewable())
                                <img src="{{ $photo->temporaryUrl() }}" alt="" class="size-20 rounded object-cover">
                            @endif
                            <button type="button" wire:click="removeUpload({{ $i }})" class="absolute -end-2 -top-2 rounded-full bg-zinc-900 p-1 text-white"
                                    aria-label="{{ __('bookings.delete_photo') }}"><flux:icon name="x-mark" class="size-4" /></button>
                        </div>
                    @endforeach
                </div>
            @endif
        </details>

        <div class="flex gap-3">
            <flux:button variant="primary" type="submit" class="min-h-12 flex-1 sm:flex-none sm:px-8" data-test="save-booking">
                {{ __('bookings.save') }}
            </flux:button>
            <flux:button :href="$form->booking ? route('bookings.show', $form->booking) : route('dashboard')" wire:navigate class="min-h-12">
                {{ __('app.actions.cancel') }}
            </flux:button>
        </div>
    </form>
</section>
