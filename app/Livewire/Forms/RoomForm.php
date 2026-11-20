<?php

namespace App\Livewire\Forms;

use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Validation\Rule;
use Livewire\Form;

class RoomForm extends Form
{
    public ?Room $room = null;

    public string $number = '';

    public ?int $room_type_id = null;

    // Numeric inputs are untyped on purpose: validation must see the raw input
    // (a typed int property would silently truncate 1500.5 to 1500).
    public $capacity = 2;

    public $general_rent = '';

    public $weekend_rent = '';

    public $sort_order = 0;

    public bool $is_active = true;

    public string $notes = '';

    public function setRoom(Room $room): void
    {
        $this->room = $room;
        $this->fill($room->only(['number', 'room_type_id', 'capacity', 'general_rent', 'weekend_rent', 'sort_order', 'is_active']));
        $this->notes = (string) $room->notes;
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'number' => ['required', 'string', 'max:50', Rule::unique(Room::class)->ignore($this->room?->id)],
            'room_type_id' => ['required', 'integer', Rule::exists(RoomType::class, 'id')],
            'capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'general_rent' => ['required', 'integer', 'min:0', 'max:10000000'],
            'weekend_rent' => ['required', 'integer', 'min:0', 'max:10000000'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65000'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return collect(['number', 'capacity', 'general_rent', 'weekend_rent', 'sort_order', 'notes'])
            ->mapWithKeys(fn ($f) => [$f => __("rooms.{$f}")])
            ->put('room_type_id', __('rooms.type'))
            ->all();
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        $this->number = trim($this->number);
        $data = $this->validate();
        $data['notes'] = blank($data['notes']) ? null : $data['notes'];

        return $data;
    }
}
