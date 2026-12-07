<?php

namespace App\Http\Controllers\Ensembles;

use App\Http\Controllers\Controller;
use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SwitchEnsembleController extends Controller
{
    /**
     * Make the ensemble the one the user is working in, then return
     * them to the dashboard. Only the user's own ensembles are allowed.
     */
    public function __invoke(Request $request, Ensemble $ensemble): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_if($ensemble->secLevelOf($user) === null, 403);

        $user->switchEnsemble($ensemble);

        return redirect()->route('dashboard');
    }
}
