<?php

namespace App\Enums;

/**
 * Security level of a member within one ensemble. Lower means more power.
 */
enum SecLevel: int
{
    case Admin = 1;
    case Moderator = 2;
    case Member = 3;
    case Guest = 5;

    /**
     * The name shown to people.
     */
    public function label(): string
    {
        return __($this->name);
    }
}
