<?php

namespace App\Http\Controllers;

use App\Support\RandomQuote;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Everyone is in Victoria for now, so a "day" runs on Melbourne time.
     */
    private const DAY_TIMEZONE = 'Australia/Melbourne';

    /**
     * Show the home screen. The welcome greeting only appears on the
     * first visit of the day, and again after logging in.
     */
    public function __invoke(Request $request): View
    {
        $today = now(self::DAY_TIMEZONE)->toDateString();
        $showGreeting = $request->session()->get('greeted_on') !== $today;

        $request->session()->put('greeted_on', $today);

        return view('dashboard', [
            'showGreeting' => $showGreeting,
            'quote' => $request->user() ? RandomQuote::for($request->user()) : null,
            'quoteShowsBand' => ($request->user()?->openEnsembles()->count() ?? 0) > 1,
        ]);
    }
}
