<?php

namespace App\Enums;

/**
 * Whether an event is happening. Stored as a word on the event.
 */
enum EventStatus: string
{
    case Confirmed = 'confirmed';
    case Tbc = 'tbc';
    case Cancelled = 'cancelled';

    /**
     * The word people see on screen.
     */
    public function label(): string
    {
        return match ($this) {
            self::Confirmed => __('Confirmed'),
            self::Tbc => __('TBC'),
            self::Cancelled => __('Cancelled'),
        };
    }
}
