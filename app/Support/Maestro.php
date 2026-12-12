<?php

namespace App\Support;

use Spatie\Activitylog\Models\Activity;

/**
 * Maestro is the name shown for things the app does by itself, such as starting
 * a band's All Members group or keeping it up to date. It is only a label:
 * those log entries have no person behind them, and there is no Maestro account.
 */
class Maestro
{
    public const NAME = 'Maestro';

    /**
     * Make sure a log entry written by the app is not credited to whoever was
     * signed in at the time.
     */
    public static function claim(mixed $entry): void
    {
        if (! $entry instanceof Activity || $entry->causer_id === null) {
            return;
        }

        $entry->causer_id = null;
        $entry->causer_type = null;
        $entry->save();
    }
}
