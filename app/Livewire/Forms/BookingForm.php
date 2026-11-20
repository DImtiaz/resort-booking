<?php

namespace App\Livewire\Forms;

use App\Enums\BookingSource;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Room;
use App\Services\RentCalculator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Livewire\Form;

/**
 * Booking create/edit fields and validation (the Livewire equivalent of a Form Request).
 * data() returns the array BookingService expects.
 */
class BookingForm extends Form
{
    public const MAX_NIGHTS = 60;

    public ?Booking $booking = null;

    public string $check_in = '';

    public string $check_out = '';

    /** @var list<array{room_id:int, rent_mode:string, amount:mixed}> */
    public array $rooms = [];

    public ?int $guest_id = null;

    public string $guest_phone = '';

    public string $guest_name = '';

    public string $guest_address = '';

    public string $guest_id_number = '';

    // Untyped so validation sees raw input (see RoomForm).
    public $adults = 2;

    public $children = 0;

    public string $source = 'phone';

    public string $notes = '';

    /** @var list<array{name:string, age:mixed, id_number:string}> */
    public array $persons = [];

    public function setBooking(Booking $booking): void
    {
        $booking->load('guest', 'bookingRooms.nights', 'persons');

        $this->booking = $booking;
        $this->check_in = $booking->check_in->toDateString();
        $this->check_out = $booking->check_out->toDateString();
        $this->guest_id = $booking->guest_id;
        $this->guest_phone = $booking->guest->phone;
        $this->guest_name = $booking->guest->name;
        $this->guest_address = (string) $booking->guest->address;
        $this->guest_id_number = (string) $booking->guest->id_number;
        $this->adults = $booking->adults;
        $this->children = $booking->children;
        $this->source = $booking->source->value;
        $this->notes = (string) $booking->notes;

        // Keep custom rents when editing: a uniform custom rent becomes "per night", anything else "total".
        $this->rooms = $booking->bookingRooms->map(function ($br) {
            $custom = $br->nights->where('is_custom', true)->isNotEmpty();
            $rents = $br->nights->pluck('rent')->unique();

            return [
                'room_id' => $br->room_id,
                'rent_mode' => ! $custom ? RentCalculator::MODE_AUTO : ($rents->count() === 1 ? RentCalculator::MODE_PER_NIGHT : RentCalculator::MODE_TOTAL),
                'amount' => ! $custom ? '' : ($rents->count() === 1 ? $rents->first() : $br->nights->sum('rent')),
            ];
        })->values()->all();

        $this->persons = $booking->persons->map(fn ($p) => [
            'name' => $p->name, 'age' => $p->age ?? '', 'id_number' => (string) $p->id_number,
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'check_in' => ['required', 'date_format:Y-m-d'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in', 'before_or_equal:'.$this->latestCheckOut()],
            'rooms' => ['required', 'array', 'min:1'],
            'rooms.*.room_id' => ['required', 'integer', 'distinct', Rule::exists(Room::class, 'id')],
            'rooms.*.rent_mode' => ['required', Rule::in(RentCalculator::MODES)],
            'rooms.*.amount' => ['nullable', 'required_unless:rooms.*.rent_mode,auto', 'integer', 'min:0', 'max:10000000'],
            'guest_phone' => ['required', 'string', 'max:30', function ($attr, $value, $fail) {
                $digits = strlen(Guest::normalizePhone($value));
                if ($digits < 6 || $digits > 15) {
                    $fail(__('validation.digits_between', ['attribute' => __('bookings.phone'), 'min' => 6, 'max' => 15]));
                }
            }],
            'guest_name' => ['required', 'string', 'max:150'],
            'guest_address' => ['nullable', 'string', 'max:255'],
            'guest_id_number' => ['nullable', 'string', 'max:50'],
            'adults' => ['required', 'integer', 'min:1', 'max:100'],
            'children' => ['required', 'integer', 'min:0', 'max:100'],
            'source' => ['required', new Enum(BookingSource::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'persons' => ['array', 'max:50'],
            'persons.*.name' => ['nullable', 'string', 'max:150'],
            'persons.*.age' => ['nullable', 'integer', 'min:0', 'max:120'],
            'persons.*.id_number' => ['nullable', 'string', 'max:50'],
        ];
    }

    private function latestCheckOut(): string
    {
        $in = strtotime($this->check_in) ?: time();

        return date('Y-m-d', strtotime('+'.self::MAX_NIGHTS.' days', $in));
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'check_in' => __('bookings.check_in'),
            'check_out' => __('bookings.check_out'),
            'rooms' => __('bookings.rooms'),
            'rooms.*.amount' => __('bookings.rent'),
            'guest_phone' => __('bookings.phone'),
            'guest_name' => __('bookings.name'),
            'guest_address' => __('bookings.address'),
            'guest_id_number' => __('bookings.id_number'),
            'adults' => __('bookings.adults'),
            'children' => __('bookings.children'),
            'source' => __('bookings.source'),
            'notes' => __('bookings.notes'),
            'persons.*.name' => __('bookings.person_name'),
            'persons.*.age' => __('bookings.person_age'),
        ];
    }

    /** Validated data in the shape BookingService::create()/update() expects. */
    public function data(): array
    {
        $v = $this->validate();

        return [
            'check_in' => $v['check_in'],
            'check_out' => $v['check_out'],
            'adults' => (int) $v['adults'],
            'children' => (int) $v['children'],
            'source' => $v['source'],
            'notes' => $v['notes'] ?? null,
            'guest' => [
                'id' => $this->guest_id,
                'name' => $v['guest_name'],
                'phone' => $v['guest_phone'],
                'address' => $v['guest_address'] ?? null,
                'id_number' => $v['guest_id_number'] ?? null,
            ],
            'rooms' => array_map(fn ($r) => [
                'room_id' => (int) $r['room_id'],
                'rent_mode' => $r['rent_mode'],
                'amount' => $r['rent_mode'] === RentCalculator::MODE_AUTO ? null : (int) $r['amount'],
            ], $v['rooms']),
            'persons' => array_values(array_filter($v['persons'] ?? [], fn ($p) => filled($p['name'] ?? null))),
        ];
    }
}
