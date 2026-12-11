<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ShowOwnProfileController extends Controller
{
    /**
     * "Profile" in the name menu: your profile in the ensemble you are looking at.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();
        $ensemble = $user->currentEnsemble();

        if ($ensemble === null) {
            return redirect()->route('dashboard');
        }

        return redirect()->route('ensemble.members.show', $user->membershipOf($ensemble));
    }
}
