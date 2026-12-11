<?php

namespace App\Http\Controllers;

use App\Models\Ensemble;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationController extends Controller
{
    /**
     * The super admin signs in as one of an ensemble's members.
     */
    public function start(Request $request, Ensemble $ensemble, User $user): RedirectResponse
    {
        /** @var User $superAdmin */
        $superAdmin = $request->user();

        abort_unless($ensemble->users()->whereKey($user->id)->exists(), 404);
        abort_if($user->is($superAdmin) || $user->is_super_admin || Impersonation::active(), 403);

        activity('impersonation')
            ->causedBy($superAdmin)
            ->performedOn($user)
            ->event('started')
            ->withProperties(['ensemble_id' => $ensemble->id])
            ->log('Signed in as '.$user->name);

        Auth::login($user);

        // Never carry the super admin's password check over to the member.
        $request->session()->forget('auth.password_confirmed_at');
        $request->session()->put(Impersonation::SESSION_KEY, $superAdmin->id);
        $request->session()->put(Impersonation::RETURN_KEY, route('super-admin.ensembles.show', $ensemble));

        return redirect()->route('dashboard');
    }

    /**
     * The super admin goes back to their own account.
     */
    public function stop(Request $request): RedirectResponse
    {
        $superAdmin = Impersonation::impersonator();

        abort_if($superAdmin === null, 403);

        $returnTo = $request->session()->get(Impersonation::RETURN_KEY, route('super-admin.ensembles'));

        /** @var User $member */
        $member = $request->user();

        $request->session()->forget([Impersonation::SESSION_KEY, Impersonation::RETURN_KEY, 'auth.password_confirmed_at']);

        Auth::login($superAdmin);

        activity('impersonation')
            ->causedBy($superAdmin)
            ->performedOn($member)
            ->event('stopped')
            ->log('Stopped being signed in as '.$member->name);

        return redirect()->to($returnTo);
    }
}
