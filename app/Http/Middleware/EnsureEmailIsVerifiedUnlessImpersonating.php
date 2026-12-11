<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Http\Request;

/**
 * The usual "please verify your email" check, except when the super admin is
 * signed in as someone who hasn't verified yet: the app opens as normal so the
 * banner and its Stop button are always there.
 */
class EnsureEmailIsVerifiedUnlessImpersonating extends EnsureEmailIsVerified
{
    /**
     * @param  Request  $request
     * @param  string|null  $redirectToRoute
     */
    public function handle($request, Closure $next, $redirectToRoute = null): mixed
    {
        if (Impersonation::active()) {
            return $next($request);
        }

        return parent::handle($request, $next, $redirectToRoute);
    }
}
