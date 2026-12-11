<?php

namespace App\Models;

use App\Enums\InvitationStatus;
use App\Enums\Role;
use Carbon\CarbonInterface;
use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * An emailed invitation to join an ensemble. Only a hash of the token is
 * kept; the plain token only ever exists in the emailed link.
 * Invitations are kept once used, so the ensemble has a history of them.
 *
 * @property int $id
 * @property int $ensemble_id
 * @property int|null $invited_by
 * @property string $first_name
 * @property string $last_name
 * @property-read string $name
 * @property string $email
 * @property Role $role
 * @property CarbonInterface|null $access_until
 * @property InvitationStatus $status
 * @property string $token
 * @property Carbon $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Ensemble $ensemble
 * @property-read User|null $inviter
 */
#[Fillable(['first_name', 'last_name', 'email', 'role', 'access_until', 'status', 'token', 'expires_at', 'invited_by'])]
class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    /**
     * How many days an invitation link keeps working.
     */
    public const int VALID_DAYS = 7;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'access_until' => 'date',
            'status' => InvitationStatus::class,
            'expires_at' => 'datetime',
        ];
    }

    /**
     * The person's full name, for showing on screen.
     *
     * @return Attribute<string, never>
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->first_name.' '.$this->last_name));
    }

    /**
     * @return BelongsTo<Ensemble, $this>
     */
    public function ensemble(): BelongsTo
    {
        return $this->belongsTo(Ensemble::class);
    }

    /**
     * The person who sent the invitation.
     *
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /**
     * The groups the person goes into when they join.
     *
     * @return BelongsToMany<Group, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class)->withTimestamps();
    }

    /**
     * Find an invitation by the plain token from its link.
     */
    public static function findByToken(string $token): ?self
    {
        return static::query()->where('token', static::hashToken($token))->first();
    }

    /**
     * Hash a plain token for keeping and looking up.
     */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Whether the link is past its expiry.
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * When the link was last sent. Every send gives a fresh 7 day link.
     */
    public function sentAt(): CarbonInterface
    {
        return $this->expires_at->copy()->subDays(self::VALID_DAYS);
    }

    /**
     * Where the invitation is up to, counting a pending one that has run out as timed out.
     */
    public function currentStatus(): InvitationStatus
    {
        if ($this->status === InvitationStatus::Pending && $this->isExpired()) {
            return InvitationStatus::TimedOut;
        }

        return $this->status;
    }

    /**
     * Whether the link can still be used to join.
     */
    public function isOpen(): bool
    {
        return $this->currentStatus() === InvitationStatus::Pending;
    }

    /**
     * The account that already uses the invited email address, if there is one.
     */
    public function existingUser(): ?User
    {
        return User::query()->whereRaw('lower(email) = ?', [mb_strtolower($this->email)])->first();
    }
}
