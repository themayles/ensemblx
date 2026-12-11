<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While the super admin is signed in as someone else, keep their password,
 * two factor and passkeys out of reach.
 */
class BlockWhileImpersonating
{
    /**
     * The pages and requests that are off limits while signed in as someone else.
     *
     * @var list<string>
     */
    public const BLOCKED_ROUTES = [
        'security.edit',
        'user-password.update',
        'password.confirm',
        'password.confirmation',
        'password.confirm.store',
        'two-factor.*',
        'passkey.confirm*',
        'passkey.registration-options',
        'passkey.store',
        'passkey.destroy',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (Impersonation::active() && $request->routeIs(self::BLOCKED_ROUTES) && ! $request->routeIs('two-factor.login*')) {
            abort(403, __('You can\'t change this while signed in as someone else.'));
        }

        return $next($request);
    }
}
