<?php

namespace App\Services;

use App\Models\Room;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Works out the rent for each night of a room.
 *
 * A "night" is identified by the date it STARTS on. A stay from Fri 5th to Sun 7th has two nights:
 * the 5th and the 6th. The check-out date itself is not a night.
 * A night is a weekend night when its start day is one of the weekend days in Settings (default Fri + Sat).
 *
 * Every method returns a list of nights:
 *   [['date' => '2026-12-05', 'rent' => 2500, 'is_weekend' => true, 'is_custom' => false], ...]
 */
class RentCalculator
{
    public const MODE_AUTO = 'auto';

    public const MODE_PER_NIGHT = 'per_night';

    public const MODE_TOTAL = 'total';

    public const MODES = [self::MODE_AUTO, self::MODE_PER_NIGHT, self::MODE_TOTAL];

    /** @var list<int> ISO weekday numbers */
    private array $weekendDays;

    /** @param  list<int>|null  $weekendDays  defaults to Settings */
    public function __construct(?array $weekendDays = null)
    {
        $this->weekendDays = $weekendDays ?? Setting::weekendDays();
    }

    /** @return list<CarbonImmutable> the start date of every night */
    public function nightsBetween(CarbonInterface|string $checkIn, CarbonInterface|string $checkOut): array
    {
        $date = CarbonImmutable::parse($checkIn)->startOfDay();
        $end = CarbonImmutable::parse($checkOut)->startOfDay();

        $nights = [];
        while ($date->lt($end)) {
            $nights[] = $date;
            $date = $date->addDay();
        }

        return $nights;
    }

    public function isWeekend(CarbonInterface $night): bool
    {
        return in_array($night->dayOfWeekIso, $this->weekendDays, true);
    }

    /** Standard rates: general rent, or weekend rent on weekend nights. */
    public function suggest(Room $room, CarbonInterface|string $checkIn, CarbonInterface|string $checkOut): array
    {
        return array_map(fn (CarbonImmutable $night) => [
            'date' => $night->toDateString(),
            'rent' => $this->isWeekend($night) ? $room->weekend_rent : $room->general_rent,
            'is_weekend' => $this->isWeekend($night),
            'is_custom' => false,
        ], $this->nightsBetween($checkIn, $checkOut));
    }

    /** The same custom rent for every night. */
    public function perNight(Room $room, CarbonInterface|string $checkIn, CarbonInterface|string $checkOut, int $rent): array
    {
        return array_map(fn (array $night) => ['rent' => $rent, 'is_custom' => true] + $night, $this->suggest($room, $checkIn, $checkOut));
    }

    /**
     * A flat total for the whole stay, split into whole taka. Any remainder goes 1 taka at a time
     * to the LAST nights, so the nights always add up to exactly $total (e.g. 5000 / 3 = 1666, 1667, 1667).
     */
    public function flatTotal(Room $room, CarbonInterface|string $checkIn, CarbonInterface|string $checkOut, int $total): array
    {
        $nights = $this->suggest($room, $checkIn, $checkOut);
        $count = count($nights);
        if ($count === 0) {
            return [];
        }

        $base = intdiv($total, $count);
        $remainder = $total % $count;

        foreach ($nights as $i => $night) {
            $nights[$i] = ['rent' => $base + ($i >= $count - $remainder ? 1 : 0), 'is_custom' => true] + $night;
        }

        return $nights;
    }

    /** Dispatch on the rent mode chosen in the booking form. */
    public function forMode(Room $room, CarbonInterface|string $checkIn, CarbonInterface|string $checkOut, string $mode, ?int $amount = null): array
    {
        return match ($mode) {
            self::MODE_AUTO => $this->suggest($room, $checkIn, $checkOut),
            self::MODE_PER_NIGHT => $this->perNight($room, $checkIn, $checkOut, (int) $amount),
            self::MODE_TOTAL => $this->flatTotal($room, $checkIn, $checkOut, (int) $amount),
            default => throw new InvalidArgumentException("Unknown rent mode [{$mode}]"),
        };
    }

    /** @param  list<array{rent:int}>  $nights */
    public static function sum(array $nights): int
    {
        return array_sum(array_column($nights, 'rent'));
    }
}
