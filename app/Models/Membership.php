<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * One person's place in one ensemble.
 *
 * @property int $id
 * @property int $ensemble_id
 * @property int $user_id
 * @property Role $role
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read Ensemble $ensemble
 */
class Membership extends Pivot
{
    protected $table = 'ensemble_user';

    public $incrementing = true;

    /**
     * Keep the ensemble's All Members group up to date as people join
     * or their role changes. Leaving the ensemble removes them by cascade.
     */
    protected static function booted(): void
    {
        static::created(fn (Membership $membership) => Group::syncAllMembers($membership));

        static::updated(function (Membership $membership) {
            if ($membership->wasChanged('role')) {
                Group::syncAllMembers($membership);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => Role::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Ensemble, $this>
     */
    public function ensemble(): BelongsTo
    {
        return $this->belongsTo(Ensemble::class);
    }

    /**
     * The groups this person is in, within this ensemble.
     *
     * @return BelongsToMany<Group, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'group_membership', 'membership_id', 'group_id')
            ->withTimestamps();
    }
}
