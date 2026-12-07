<?php

namespace App\Models;

use App\Enums\SecLevel;
use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An emailed invitation to join an ensemble. Only a hash of the token is
 * stored; the plain token only ever exists in the emailed link.
 *
 * @property int $id
 * @property int $ensemble_id
 * @property int|null $invited_by
 * @property string $name
 * @property string $email
 * @property SecLevel $seclevel
 * @property Carbon|null $access_until
 * @property string $token
 * @property Carbon $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'seclevel', 'access_until', 'token', 'expires_at', 'invited_by'])]
class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    /**
     * How long an invitation link stays valid.
     */
    public const int VALID_DAYS = 7;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seclevel' => SecLevel::class,
            'access_until' => 'date',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * The ensemble the invitation is for.
     *
     * @return BelongsTo<Ensemble, $this>
     */
    public function ensemble(): BelongsTo
    {
        return $this->belongsTo(Ensemble::class);
    }

    /**
     * Find an invitation by the plain token from its link.
     */
    public static function findByToken(string $token): ?self
    {
        return static::query()->where('token', static::hashToken($token))->first();
    }

    /**
     * Hash a plain token for storage and lookup.
     */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Whether the invitation link is past its expiry.
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
