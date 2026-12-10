<?php

namespace App\Enums;

/**
 * What a person can do in one ensemble. Stored as a word on the membership.
 */
enum Role: string
{
    case Admin = 'admin';
    case Moderator = 'moderator';
    case Member = 'member';
    case Guest = 'guest';

    /**
     * The word people see on screen.
     */
    public function label(): string
    {
        return match ($this) {
            self::Admin => __('Admin'),
            self::Moderator => __('Moderator'),
            self::Member => __('Member'),
            self::Guest => __('Guest'),
        };
    }
}
