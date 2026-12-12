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
     * The role in lower case with "a" or "an" in front, for sentences
     * like "join as a member" or "join as an admin".
     */
    public function withArticle(): string
    {
        return match ($this) {
            self::Admin => __('an admin'),
            self::Moderator => __('a moderator'),
            self::Member => __('a member'),
            self::Guest => __('a guest'),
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
     * Admins and moderators add events, change them and choose who they are for.
     * Changing the status to Cancelled is how a moderator calls one off.
     */
    public function canEditEvents(): bool
    {
        return in_array($this, [self::Admin, self::Moderator], true);
    }

    /**
     * Only admins delete events.
     */
    public function canDeleteEvents(): bool
    {
        return $this === self::Admin;
    }

    /**
     * Everyone except guests adds quotes.
     */
    public function canAddQuotes(): bool
    {
        return $this !== self::Guest;
    }

    /**
     * Admins remove any quote. Anyone else only ones they said or added.
     */
    public function canRemoveAnyQuote(): bool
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
     * Admins and moderators see the ensemble admin section.
     */
    public function canViewAdmin(): bool
    {
        return in_array($this, [self::Admin, self::Moderator], true);
    }

    /**
     * Everyone except guests is in an ensemble's All Members group.
     */
    public function belongsInAllMembers(): bool
    {
        return $this !== self::Guest;
    }

    /**
     * Admins and moderators invite people to join the ensemble.
     */
    public function canInvite(): bool
    {
        return in_array($this, [self::Admin, self::Moderator], true);
    }

    /**
     * The roles this person may give someone they invite.
     * Only admins can invite another admin.
     *
     * @return list<Role>
     */
    public function invitableRoles(): array
    {
        return match ($this) {
            self::Admin => self::cases(),
            self::Moderator => [self::Moderator, self::Member, self::Guest],
            default => [],
        };
    }

    /**
     * Whether this person may invite someone with the given role,
     * or resend or cancel an invitation for that role.
     */
    public function canInviteAs(Role $role): bool
    {
        return in_array($role, $this->invitableRoles(), true);
    }
}
