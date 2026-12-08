<?php

namespace App\Models;

use App\Enums\SecLevel;
use App\Exceptions\LastAdminException;
use Carbon\CarbonInterface;
use Database\Factories\EnsembleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name'])]
class Ensemble extends Model
{
    /** @use HasFactory<EnsembleFactory> */
    use HasFactory;

    /**
     * The users who belong to the ensemble.
     *
     * @return BelongsToMany<User, $this, Membership, 'membership'>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(Membership::class)
            ->as('membership')
            ->withPivot(['seclevel', 'is_committee', 'is_active', 'access_until'])
            ->withTimestamps();
    }

    /**
     * The invitations sent for the ensemble.
     *
     * @return HasMany<Invitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    /**
     * The user's security level in the ensemble, or null if they are not a member.
     */
    public function secLevelOf(User $user): ?SecLevel
    {
        $seclevel = $this->users()
            ->where('users.id', $user->id)
            ->value('ensemble_user.seclevel');

        return $seclevel === null ? null : SecLevel::from((int) $seclevel);
    }

    /**
     * The user's security level in the ensemble, or null if they are not
     * a member or their membership gives no access (inactive, or past its
     * access until date). Use this for what the user may do.
     */
    public function activeSecLevelOf(User $user): ?SecLevel
    {
        $seclevel = $this->users()
            ->where('users.id', $user->id)
            ->where(Membership::givesAccess())
            ->value('ensemble_user.seclevel');

        return $seclevel === null ? null : SecLevel::from((int) $seclevel);
    }

    /**
     * Whether someone with the given email address is already a member.
     */
    public function hasMemberWithEmail(string $email): bool
    {
        return $this->users()->where('email', $email)->exists();
    }

    /**
     * Add a user to the ensemble at the given security level. Only a Guest
     * keeps an access until date.
     */
    public function addMember(User $user, SecLevel $seclevel, ?CarbonInterface $accessUntil = null): void
    {
        $this->users()->attach($user, [
            'seclevel' => $seclevel->value,
            'access_until' => $seclevel === SecLevel::Guest ? $accessUntil?->toDateString() : null,
        ]);
    }

    /**
     * Change a member's security level. Moving a Guest to any other level
     * clears their access until date, since only Guests have one.
     *
     * @throws LastAdminException
     */
    public function changeSecLevel(User $user, SecLevel $seclevel): void
    {
        $attributes = ['seclevel' => $seclevel->value];

        if ($seclevel !== SecLevel::Guest) {
            $attributes['access_until'] = null;
        }

        $this->users()->updateExistingPivot($user->id, $attributes);
    }

    /**
     * Make a member active or inactive in the ensemble. Reactivating a
     * member whose access until date has passed clears that date, or
     * they would stay without access.
     *
     * @throws LastAdminException
     */
    public function setMemberActive(User $user, bool $active): void
    {
        $attributes = ['is_active' => $active];

        if ($active && $this->membershipOf($user)?->accessHasEnded()) {
            $attributes['access_until'] = null;
        }

        $this->users()->updateExistingPivot($user->id, $attributes);
    }

    /**
     * Set or clear a Guest's access until date. Other levels never have one.
     */
    public function setMemberAccessUntil(User $user, ?CarbonInterface $accessUntil): void
    {
        if ($this->secLevelOf($user) !== SecLevel::Guest) {
            return;
        }

        $this->users()->updateExistingPivot($user->id, ['access_until' => $accessUntil?->toDateString()]);
    }

    /**
     * The user's membership of the ensemble, or null if they are not a member.
     */
    public function membershipOf(User $user): ?Membership
    {
        return $this->users()->where('users.id', $user->id)->first()?->membership;
    }

    /**
     * Put a member on or take them off the committee.
     */
    public function setMemberCommittee(User $user, bool $committee): void
    {
        $this->users()->updateExistingPivot($user->id, ['is_committee' => $committee]);
    }

    /**
     * Remove a user from the ensemble. Their account is kept.
     *
     * @throws LastAdminException
     */
    public function removeMember(User $user): void
    {
        $this->users()->detach($user->id);
    }
}
