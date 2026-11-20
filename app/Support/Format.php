<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Locale-aware display formatting. In Bangla, digits become ০-৯ and numbers use
 * South Asian grouping (1,25,000). Use the global helpers in app/helpers.php from Blade.
 */
class Format
{
    private const BN_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    private const BN_MONTHS = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];

    private const BN_DAYS = ['রবি', 'সোম', 'মঙ্গল', 'বুধ', 'বৃহঃ', 'শুক্র', 'শনি'];

    public static function isBangla(): bool
    {
        return app()->getLocale() === 'bn';
    }

    /** Replace Western digits with Bangla digits when the locale is Bangla. */
    public static function digits(string $text): string
    {
        return self::isBangla() ? strtr($text, array_combine(range(0, 9), self::BN_DIGITS)) : $text;
    }

    /** 125000 → "1,25,000" (en) / "১,২৫,০০০" (bn). */
    public static function number(int|float|null $value): string
    {
        $value = (int) round((float) $value);
        $sign = $value < 0 ? '-' : '';
        $s = (string) abs($value);

        if (strlen($s) > 3) {
            $last3 = substr($s, -3);
            $rest = substr($s, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $s = $rest.','.$last3;
        }

        return self::digits($sign.$s);
    }

    /** 2500 → "৳ 2,500" / "৳ ২,৫০০". Whole taka only. */
    public static function money(int|float|null $value): string
    {
        return Setting::get('currency_symbol', '৳').' '.self::number($value);
    }

    /** "20 Nov 2026" / "২০ নভেম্বর ২০২৬". */
    public static function date(CarbonInterface|string|null $date): string
    {
        if ($date === null || $date === '') {
            return '';
        }
        $date = Carbon::parse($date);

        if (! self::isBangla()) {
            return $date->format('j M Y');
        }

        return self::digits($date->day.' '.self::BN_MONTHS[$date->month - 1].' '.$date->year);
    }

    /** Short weekday name: "Fri" / "শুক্র". */
    public static function weekday(CarbonInterface|string $date): string
    {
        $date = Carbon::parse($date);

        return self::isBangla() ? self::BN_DAYS[$date->dayOfWeek] : $date->format('D');
    }

    /** Bangla month name list or English, for month pickers. */
    public static function monthName(int $month): string
    {
        return self::isBangla() ? self::BN_MONTHS[$month - 1] : Carbon::create(2000, $month, 1)->format('F');
    }
}
