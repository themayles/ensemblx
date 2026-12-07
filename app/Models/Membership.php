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
        ];
    }

    /**
     * Every ensemble must keep at least one admin, so the last admin
     * can be neither removed nor moved to a lower security level.
     */
    protected static function booted(): void
    {
        static::updating(function (Membership $membership): void {
            if ($membership->wasAdmin() && $membership->seclevel !== SecLevel::Admin) {
                $membership->ensureAnotherAdminExists();
            }
        });

        static::deleting(function (Membership $membership): void {
            if ($membership->wasAdmin()) {
                $membership->ensureAnotherAdminExists();
            }
        });
    }

    /**
     * Whether the membership is stored as Admin in the database.
     */
    protected function wasAdmin(): bool
    {
        $original = $this->getOriginal('seclevel');

        return $original === SecLevel::Admin || (int) $original === SecLevel::Admin->value;
    }

    /**
     * @throws LastAdminException
     */
    protected function ensureAnotherAdminExists(): void
    {
        $admins = static::query()
            ->where('ensemble_id', $this->ensemble_id)
            ->where('seclevel', SecLevel::Admin->value)
            ->count();

        if ($admins <= 1) {
            throw new LastAdminException;
        }
    }
}
