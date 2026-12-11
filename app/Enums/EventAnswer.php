<?php

namespace App\Enums;

/**
 * A person's answer to whether they'll be at an event. Yes or no, no maybe.
 */
enum EventAnswer: string
{
    case Yes = 'yes';
    case No = 'no';

    /**
     * The words people see on screen.
     */
    public function label(): string
    {
        return match ($this) {
            self::Yes => __('I\'ll be there'),
            self::No => __('Can\'t make it'),
        };
    }
}
