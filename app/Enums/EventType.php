<?php

namespace App\Enums;

/**
 * What kind of event it is. Stored as a word on the event.
 */
enum EventType: string
{
    case Performance = 'performance';
    case Rehearsal = 'rehearsal';
    case Meeting = 'meeting';
    case Social = 'social';
    case Other = 'other';

    /**
     * The word people see on screen.
     */
    public function label(): string
    {
        return match ($this) {
            self::Performance => __('Performance'),
            self::Rehearsal => __('Rehearsal'),
            self::Meeting => __('Meeting'),
            self::Social => __('Social'),
            self::Other => __('Other'),
        };
    }
}
