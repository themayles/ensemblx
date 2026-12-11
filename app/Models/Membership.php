<?php

namespace App\Models;

use App\Enums\Role;
use Carbon\CarbonInterface;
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
 * @property CarbonInterface|null $access_until
 * @property string|null $phone
 * @property string|null $town
 * @property string|null $fun_fact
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
            'access_until' => 'date',
        ];
    }

    /**
     * Whether this is a guest whose last day has passed, in the ensemble's time zone.
     * They stay listed in the ensemble but can't open it.
     */
    public function hasEnded(string $timezone): bool
    {
        if ($this->role !== Role::Guest || $this->access_until === null) {
            return false;
        }

        return $this->access_until->toDateString() < now($timezone)->toDateString();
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
