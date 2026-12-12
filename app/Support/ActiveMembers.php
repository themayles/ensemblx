<?php

namespace App\Support;

use App\Models\Ensemble;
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
     * Give an ensemble to look at that band only.
     *
     * @return Collection<int, array{name: string, photo: ?string}>
     */
    public static function for(User $user, ?Ensemble $only = null): Collection
    {
        $ensembles = $user->openEnsembles($only)->keyBy('id');

        if ($ensembles->isEmpty()) {
            return collect();
        }

        $memberships = Membership::query()
            ->with('user')
            ->whereIn('ensemble_id', $ensembles->keys())
            ->where('user_id', '!=', $user->id)
            ->whereHas('user', fn ($query) => $query->where('last_seen_at', '>=', now()->subHours(self::HOURS)))
            ->get();

        /** @var array<int, array{seen: int, name: string, photo: ?string}> $people */
        $people = [];

        foreach ($memberships as $membership) {
            // A guest whose last day has passed is no longer one of your band.
            if ($membership->hasEnded($ensembles[$membership->ensemble_id]->timezone)) {
                continue;
            }

            $id = $membership->user_id;
            $photo = $membership->photoUrl();

            // One entry per person; use a band photo if any of the shared bands has one.
            if (! isset($people[$id]) || ($people[$id]['photo'] === null && $photo !== null)) {
                $people[$id] = [
                    'seen' => $membership->user->last_seen_at?->getTimestamp() ?? 0,
                    'name' => $membership->user->name,
                    'photo' => $photo,
                ];
            }
        }

        return collect($people)
            ->sortByDesc(fn (array $person): int => $person['seen'])
            ->map(fn (array $person): array => ['name' => $person['name'], 'photo' => $person['photo']])
            ->values();
    }
}
