<?php

namespace App\Models;

use App\Enums\SecLevel;
use App\Exceptions\LastAdminException;
use Database\Factories\EnsembleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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
            ->withPivot(['seclevel', 'is_committee'])
            ->withTimestamps();
    }

    /**
     * Add a user to the ensemble at the given security level.
     */
    public function addMember(User $user, SecLevel $seclevel): void
    {
        $this->users()->attach($user, ['seclevel' => $seclevel->value]);
    }

    /**
     * Change a member's security level.
     *
     * @throws LastAdminException
     */
    public function changeSecLevel(User $user, SecLevel $seclevel): void
    {
        $this->users()->updateExistingPivot($user->id, ['seclevel' => $seclevel->value]);
    }

    /**
     * Remove a user from the ensemble.
     *
     * @throws LastAdminException
     */
    public function removeMember(User $user): void
    {
        $this->users()->detach($user->id);
    }
}
