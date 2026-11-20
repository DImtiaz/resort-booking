<?php

namespace App\Enums;

enum BookingSource: string
{
    case Phone = 'phone';
    case WalkIn = 'walk_in';
    case Agent = 'agent';
    case Other = 'other';

    public function label(): string
    {
        return __('enums.booking_source.'.$this->value);
    }

    /** @return array<string, string> value => translated label, for <select> options */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
