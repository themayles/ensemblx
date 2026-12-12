<?php

namespace App\Support;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The people from your bands who used ensemblx in the last 24 hours, for Home.
 * Only faces and names: never when exactly they were in.
 */
class ActiveMembers
{
    public const HOURS = 24;

    /**
     * Most recently seen first. One entry per person, however many bands you share.
     *
     * @return Collection<int, array{name: string, photo: ?string}>
     */
    public static function for(User $user): Collection
    {
        $ensembles = $user->openEnsembles()->keyBy('id');

        if ($ensembles->isEmpty()) {
            return collect();
        }

        return Membership::query()
            ->with('user')
            ->whereIn('ensemble_id', $ensembles->keys())
            ->where('user_id', '!=', $user->id)
            ->whereHas('user', fn ($query) => $query->where('last_seen_at', '>=', now()->subHours(self::HOURS)))
            ->get()
            // A guest whose last day has passed is no longer one of your band.
            ->reject(fn (Membership $membership) => $membership->hasEnded($ensembles[$membership->ensemble_id]->timezone))
            ->groupBy('user_id')
            ->map(function (Collection $memberships) {
                $withPhoto = $memberships->first(fn (Membership $membership) => $membership->photo_path !== null);
                $membership = $withPhoto ?? $memberships->first();

                return [
                    'seen' => $membership->user->last_seen_at?->getTimestamp() ?? 0,
                    'name' => $membership->user->name,
                    'photo' => $membership->photoUrl(),
                ];
            })
            ->sortByDesc('seen')
            ->map(fn (array $person) => ['name' => $person['name'], 'photo' => $person['photo']])
            ->values();
    }
}
