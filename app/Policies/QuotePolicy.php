<?php

namespace App\Policies;

use App\Models\Ensemble;
use App\Models\Quote;
use App\Models\User;

/**
 * Who can do what with an ensemble's quotes.
 *
 * Everyone in the ensemble sees them, guests included. Everyone except
 * guests adds them. A quote is removed by an admin, by the person who
 * said it, or by the person who added it. Nobody edits a quote.
 */
class QuotePolicy
{
    public function create(User $user, Ensemble $ensemble): bool
    {
        return $user->membershipOf($ensemble)?->role->canAddQuotes() ?? false;
    }

    public function delete(User $user, Quote $quote): bool
    {
        $membership = $user->membershipOf($quote->ensemble);

        if ($membership === null) {
            return false;
        }

        return $membership->role->canRemoveAnyQuote()
            || (int) $quote->created_by === (int) $user->id
            || (int) $quote->said_by_membership_id === (int) $membership->id;
    }
}
