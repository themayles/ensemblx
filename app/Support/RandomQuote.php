<?php

namespace App\Support;

use App\Models\Ensemble;
use App\Models\Quote;
use App\Models\User;

/**
 * The quote at the top of an overview, picked at random each visit.
 */
class RandomQuote
{
    /**
     * One quote from all the ensembles this person can open, or from just the one
     * given. Null when there is no quote yet.
     */
    public static function for(User $user, ?Ensemble $only = null): ?Quote
    {
        $ensembleIds = $user->openEnsembles($only)->pluck('id')->all();

        if ($ensembleIds === []) {
            return null;
        }

        return Quote::query()
            ->whereIn('ensemble_id', $ensembleIds)
            ->with(['ensemble', 'event', 'saidBy.user'])
            ->inRandomOrder()
            ->first();
    }
}
