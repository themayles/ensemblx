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

    /**
     * Admins and moderators start groups, change them and choose who is in them.
     */
    public function canEditGroups(): bool
    {
        return in_array($this, [self::Admin, self::Moderator], true);
    }

    /**
     * Only admins delete groups.
     */
    public function canDeleteGroups(): bool
    {
        return $this === self::Admin;
    }

    /**
     * Admins and moderators see the ensemble's settings.
     */
    public function canViewSettings(): bool
    {
        return in_array($this, [self::Admin, self::Moderator], true);
    }

    /**
     * Only admins change the ensemble's settings.
     */
    public function canEditSettings(): bool
    {
        return $this === self::Admin;
    }

    /**
     * Everyone except guests is in an ensemble's All Members group.
     */
    public function belongsInAllMembers(): bool
    {
        return $this !== self::Guest;
    }
}
