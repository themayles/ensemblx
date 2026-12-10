<?php

namespace App\Http\Controllers;

use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SwitchEnsembleController extends Controller
{
    /**
     * Change which ensemble the person is looking at, then go home.
     */
    public function __invoke(Request $request, Ensemble $ensemble): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->switchEnsemble($ensemble), 404);

        return redirect()->route('dashboard');
    }
}
