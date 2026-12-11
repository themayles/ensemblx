<?php

namespace App\Enums;

/**
 * Where an invitation is up to. Timed out is never stored: it is a
 * pending invitation whose link has run out.
 */
enum InvitationStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Cancelled = 'cancelled';
    case Declined = 'declined';
    case TimedOut = 'timed-out';

    /**
     * The word people see on screen.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Accepted => __('Accepted'),
            self::Cancelled => __('Cancelled'),
            self::Declined => __('Declined'),
            self::TimedOut => __('Timed out'),
        };
    }
}
