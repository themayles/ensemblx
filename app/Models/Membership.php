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
        ];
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
