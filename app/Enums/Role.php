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
}
