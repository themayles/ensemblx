<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * How dates and times look everywhere people read them, on screen and in
 * emails: "Sat 19 Dec 2026" and "7:30 pm". Change the look here, once.
 */
class Display
{
    public const DATE = 'D j M Y';

    public const TIME = 'g:i a';

    /**
     * A date, such as Sat 19 Dec 2026.
     */
    public static function date(?CarbonInterface $date): ?string
    {
        return $date?->format(self::DATE);
    }

    /**
     * A time, such as 7:30 pm. Takes a time of day ("19:30" or "19:30:00")
     * or a full date and time.
     */
    public static function time(CarbonInterface|string|null $time): ?string
    {
        if ($time instanceof CarbonInterface) {
            return $time->format(self::TIME);
        }

        if (blank($time)) {
            return null;
        }

        $parsed = Carbon::createFromFormat('H:i', substr($time, 0, 5));

        return $parsed instanceof Carbon ? $parsed->format(self::TIME) : $time;
    }
}
