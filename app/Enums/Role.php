<?php

namespace App\Enums;

/**
 * A member's role within one ensemble.
 */
enum Role: string
{
    case Admin = 'admin';
    case Moderator = 'moderator';
    case Member = 'member';
    case Guest = 'guest';

    /**
     * The name shown to people.
     */
    public function label(): string
    {
        return __($this->name);
    }
}
