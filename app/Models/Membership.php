<?php

namespace App\Models;

use App\Enums\SecLevel;
use App\Exceptions\LastAdminException;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * A user's membership of one ensemble.
 *
 * @property int $ensemble_id
 * @property int $user_id
 * @property SecLevel $seclevel
 * @property bool $is_committee
 * @property bool $is_active
 * @property Carbon|null $access_until
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Membership extends Pivot
{
    protected $table = 'ensemble_user';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seclevel' => SecLevel::class,
            'is_committee' => 'boolean',
            'is_active' => 'boolean',
            'access_until' => 'date',
        ];
    }

    /**
     * Whether the membership gives access to the ensemble right now: it is
     * active, and any access until date has not passed. A Guest's access
     * lasts to the end of their access until date.
     */
    public function hasAccess(): bool
    {
        return $this->is_active && ! $this->accessHasEnded();
    }

    /**
     * Whether the membership has an access until date that has passed.
     */
    public function accessHasEnded(): bool
    {
        return $this->access_until !== null && $this->access_until->lt(today());
    }

    /**
     * A query constraint for memberships that give access right now, the
     * same test as hasAccess(). Use it on ensemble_user queries, for example
     * $user->ensembles()->where(Membership::givesAccess()).
     */
    public static function givesAccess(): \Closure
    {
        return function ($query): void {
            $query->where('ensemble_user.is_active', true)
                ->where(fn ($query) => $query
                    ->whereNull('ensemble_user.access_until')
                    ->orWhereDate('ensemble_user.access_until', '>=', today()));
        };
    }

    /**
     * Every ensemble must keep at least one active admin, so its last active
     * admin can be neither removed, moved to a lower security level, nor
     * made inactive.
     */
    protected static function booted(): void
    {
        static::updating(function (Membership $membership): void {
            if ($membership->wasActiveAdmin() && ! $membership->isActiveAdmin()) {
                $membership->ensureAnotherActiveAdminExists();
            }
        });

        static::deleting(function (Membership $membership): void {
            if ($membership->wasActiveAdmin()) {
                $membership->ensureAnotherActiveAdminExists();
            }
        });
    }

    /**
     * Whether the membership is stored as an active Admin in the database.
     */
    protected function wasActiveAdmin(): bool
    {
        return (int) $this->getRawOriginal('seclevel') === SecLevel::Admin->value
            && (bool) $this->getRawOriginal('is_active', true);
    }

    /**
     * Whether the membership, with any unsaved changes, is an active Admin.
     */
    protected function isActiveAdmin(): bool
    {
        return $this->seclevel === SecLevel::Admin && $this->is_active !== false;
    }

    /**
     * @throws LastAdminException
     */
    protected function ensureAnotherActiveAdminExists(): void
    {
        $others = static::query()
            ->where('ensemble_id', $this->ensemble_id)
            ->where('user_id', '!=', $this->user_id)
            ->where('seclevel', SecLevel::Admin->value)
            ->where('is_active', true)
            ->count();

        if ($others === 0) {
            throw new LastAdminException;
        }
    }
}
