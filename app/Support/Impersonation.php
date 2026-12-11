<?php

namespace App\Support;

use App\Models\User;

/**
 * The super admin signed in as someone else. Only the super admin's id is kept,
 * in the session, so logging out ends it.
 */
class Impersonation
{
    public const SESSION_KEY = 'impersonator_id';

    public const RETURN_KEY = 'impersonation_return_to';

    /**
     * Whether the person using the app right now is really the super admin.
     */
    public static function active(): bool
    {
        return session()->has(self::SESSION_KEY);
    }

    /**
     * The super admin behind the current session, if any.
     */
    public static function impersonator(): ?User
    {
        $id = session()->get(self::SESSION_KEY);

        return is_numeric($id) ? User::query()->find((int) $id) : null;
    }
}
