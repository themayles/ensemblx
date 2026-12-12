<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Remember, roughly, when someone last used the app, for Home's
 * "Active in the last 24 hours" faces. Written at most every few minutes,
 * and never while a super admin is signed in as them.
 */
class TrackLastSeen
{
    public const EVERY_MINUTES = 5;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! Impersonation::active()) {
            $lastSeen = $user->last_seen_at;

            if ($lastSeen === null || $lastSeen->lt(now()->subMinutes(self::EVERY_MINUTES))) {
                // Straight to the table: no updated_at change, no model events, no audit log.
                $user->newQuery()->whereKey($user->id)->toBase()->update(['last_seen_at' => now()]);
                $user->forceFill(['last_seen_at' => now()])->syncOriginalAttribute('last_seen_at');
            }
        }

        return $next($request);
    }
}
