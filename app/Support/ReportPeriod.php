<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * An inclusive date range for reports: Daily (one date), Monthly (a whole month), Custom (from–to).
 * "Nights" in a period are the nights STARTING on each day of the range.
 */
final class ReportPeriod
{
    public const MODES = ['daily', 'monthly', 'custom'];

    public function __construct(
        public readonly string $mode,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {
        if ($to->lt($from)) {
            throw new InvalidArgumentException('Report period ends before it starts.');
        }
    }

    /** From validated input: mode + date (Y-m-d) / month (Y-m) / from + to. */
    public static function fromInput(string $mode, ?string $date = null, ?string $month = null, ?string $from = null, ?string $to = null): self
    {
        return match ($mode) {
            'daily' => new self('daily', $d = CarbonImmutable::createFromFormat('!Y-m-d', $date), $d),
            'monthly' => new self('monthly', $m = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth(), $m->endOfMonth()->startOfDay()),
            'custom' => new self('custom', CarbonImmutable::createFromFormat('!Y-m-d', $from), CarbonImmutable::createFromFormat('!Y-m-d', $to)),
            default => throw new InvalidArgumentException("Unknown report mode [{$mode}]"),
        };
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    /** Exclusive end (for overlap queries). */
    public function end(): CarbonImmutable
    {
        return $this->to->addDay();
    }

    public function label(): string
    {
        return match ($this->mode) {
            'daily' => Format::date($this->from),
            'monthly' => Format::monthName($this->from->month).' '.Format::digits((string) $this->from->year),
            default => Format::date($this->from).' – '.Format::date($this->to),
        };
    }

    public function slug(): string
    {
        return $this->from->equalTo($this->to) ? $this->from->toDateString() : $this->from->toDateString().'_'.$this->to->toDateString();
    }
}
