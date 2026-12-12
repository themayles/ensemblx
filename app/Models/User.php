<?php

namespace App\Models;

use App\Enums\StarSign;
use App\Notifications\VerifyEmailQueued;
use App\Support\Birthdays;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $first_name
 * @property string $last_name
 * @property-read string $name
 * @property string $email
 * @property int|null $current_ensemble_id
 * @property bool $is_super_admin
 * @property int $upcoming_days
 * @property Carbon|null $last_seen_at
 * @property int|null $birthday_day
 * @property int|null $birthday_month
 * @property bool $hide_birthday
 * @property bool $hide_star_sign
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['first_name', 'last_name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'upcoming_days' => 14,
        'hide_birthday' => false,
        'hide_star_sign' => false,
    ];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
            'upcoming_days' => 'integer',
            'last_seen_at' => 'datetime',
            'birthday_day' => 'integer',
            'birthday_month' => 'integer',
            'hide_birthday' => 'boolean',
            'hide_star_sign' => 'boolean',
        ];
    }

    /**
     * Send the "please confirm your email" message through the queue.
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailQueued);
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
     * The birthday as people say it, such as "19 December", or null if they left it blank.
     */
    public function birthdayLabel(): ?string
    {
        if ($this->birthday_day === null || $this->birthday_month === null) {
            return null;
        }

        return Birthdays::label($this->birthday_day, $this->birthday_month);
    }

    /**
     * The star sign that goes with the birthday, or null if they left it blank.
     */
    public function starSign(): ?StarSign
    {
        if ($this->birthday_day === null || $this->birthday_month === null) {
            return null;
        }

        return StarSign::fromBirthday($this->birthday_day, $this->birthday_month);
    }

    /**
     * The ensembles this person belongs to.
     *
     * @return BelongsToMany<Ensemble, $this, Membership, 'membership'>
     */
    public function ensembles(): BelongsToMany
    {
        return $this->belongsToMany(Ensemble::class)
            ->using(Membership::class)
            ->as('membership')
            ->withPivot('id', 'role', 'access_until', 'primary_instrument', 'instrument_other')
            ->withTimestamps();
    }

    /**
     * The ensemble this person is looking at: the one they last picked,
     * or, if they have not picked one (or have left it), the one they
     * joined or started most recently.
     */
    public function currentEnsemble(): ?Ensemble
    {
        $ensembles = $this->openEnsembles();

        if ($this->current_ensemble_id !== null) {
            $picked = $ensembles->firstWhere('id', $this->current_ensemble_id);

            if ($picked !== null) {
                return $picked;
            }
        }

        return $ensembles->first();
    }

    /**
     * The ensembles this person can open, newest joined first.
     * A guest whose last day has passed stays in the ensemble but can't open it.
     * Give an ensemble to get only that one (or none, if they can't open it).
     *
     * @return Collection<int, Ensemble>
     */
    public function openEnsembles(?Ensemble $only = null): Collection
    {
        return $this->ensembles()
            ->when($only !== null, fn ($query) => $query->whereKey($only?->id))
            ->orderByPivot('created_at', 'desc')
            ->orderByPivot('id', 'desc')
            ->get()
            ->reject(function (Ensemble $ensemble): bool {
                /** @var Membership $membership */
                $membership = $ensemble->getRelation('membership');

                return $membership->hasEnded($ensemble->timezone);
            })
            ->values();
    }

    /**
     * This person's membership of an ensemble, or null if they are not in it.
     */
    public function membershipOf(Ensemble $ensemble): ?Membership
    {
        return Membership::query()
            ->where('ensemble_id', $ensemble->id)
            ->where('user_id', $this->id)
            ->first();
    }

    /**
     * Make an ensemble the one this person is looking at.
     * Returns false, and changes nothing, if they do not belong to it or can't open it.
     */
    public function switchEnsemble(Ensemble $ensemble): bool
    {
        if (! $this->openEnsembles()->contains('id', $ensemble->id)) {
            return false;
        }

        $this->forceFill(['current_ensemble_id' => $ensemble->id])->save();

        return true;
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
