<?php

use App\Support\Format;
use Carbon\CarbonInterface;

// Short helpers for Blade. See App\Support\Format.

if (! function_exists('format_money')) {
    function format_money(int|float|null $value): string
    {
        return Format::money($value);
    }
}

if (! function_exists('format_number')) {
    function format_number(int|float|null $value): string
    {
        return Format::number($value);
    }
}

if (! function_exists('format_date')) {
    function format_date(CarbonInterface|string|null $date): string
    {
        return Format::date($date);
    }
}
