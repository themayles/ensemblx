<?php

namespace App\Actions\Users;

use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\User;
use App\Notifications\PromotedToAdmin;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

class DeleteUser
{
    /**
     * Delete the user's account.
     *
     * In every ensemble where the user is the only active admin, the
     * longest standing active member at Member level or above becomes
     * admin and is emailed. An ensemble with nobody to take over (no
     * other active members, or only guests) is deleted, since it cannot
     * run without an admin. Inactive people are never counted or promoted.
     */
    public function delete(User $user): void
    {
        /** @var array<int, array{User, Ensemble}> $promotions */
        $promotions = [];

        DB::transaction(function () use ($user, &$promotions): void {
            foreach ($this->ensemblesWithUserAsOnlyAdmin($user) as $ensemble) {
                $successor = $this->successor($ensemble, $user);

                if ($successor === null) {
                    $ensemble->delete();

                    continue;
                }

                $ensemble->changeSecLevel($successor, SecLevel::Admin);
                $promotions[] = [$successor, $ensemble];
            }

            $user->delete();
        });

        foreach ($promotions as [$successor, $ensemble]) {
            $successor->notify(new PromotedToAdmin($ensemble));
        }
    }

    /**
     * The ensembles that will be deleted along with the user's account,
     * because nobody at Member level or above is left to take over.
     *
     * @return Collection<int, Ensemble>
     */
    public function ensemblesToBeDeleted(User $user): Collection
    {
        return $this->ensemblesWithUserAsOnlyAdmin($user)
            ->filter(fn (Ensemble $ensemble): bool => $this->successor($ensemble, $user) === null)
            ->values();
    }

    /**
     * @return Collection<int, Ensemble>
     */
    protected function ensemblesWithUserAsOnlyAdmin(User $user): Collection
    {
        return $user->activeEnsembles()
            ->wherePivot('seclevel', SecLevel::Admin->value)
            ->get()
            ->filter(fn (Ensemble $ensemble): bool => $ensemble->users()
                ->wherePivot('seclevel', SecLevel::Admin->value)
                ->wherePivot('is_active', true)
                ->where('users.id', '!=', $user->id)
                ->doesntExist())
            ->values();
    }

    /**
     * @return BelongsToMany<User, Ensemble, Membership, 'membership'>
     */
    protected function otherMembers(Ensemble $ensemble, User $user): BelongsToMany
    {
        return $ensemble->users()->where('users.id', '!=', $user->id);
    }

    /**
     * The longest standing active member at Member level or above. Members who
     * joined at the same moment are separated by who registered first.
     */
    protected function successor(Ensemble $ensemble, User $user): ?User
    {
        return $this->otherMembers($ensemble, $user)
            ->wherePivot('seclevel', '<=', SecLevel::Member->value)
            ->wherePivot('is_active', true)
            ->orderBy('ensemble_user.created_at')
            ->orderBy('users.id')
            ->first();
    }
}
