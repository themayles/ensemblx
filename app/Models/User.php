<?php

namespace App\Models;

use App\Enums\SecLevel;
use App\Exceptions\LastAdminException;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $town
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property bool $is_super_admin
 * @property int|null $active_ensemble_id
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'phone', 'town', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * An ensemble must always keep at least one admin, so its last admin
     * cannot be deleted directly. App\Actions\Users\DeleteUser hands the
     * ensemble over first.
     */
    protected static function booted(): void
    {
        static::deleting(function (User $user): void {
            if ($user->isLastAdminOfAnEnsemble()) {
                throw new LastAdminException;
            }
        });
    }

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
        ];
    }

    /**
     * The ensembles the user belongs to.
     *
     * @return BelongsToMany<Ensemble, $this, Membership, 'membership'>
     */
    public function ensembles(): BelongsToMany
    {
        return $this->belongsToMany(Ensemble::class)
            ->using(Membership::class)
            ->as('membership')
            ->withPivot(['seclevel', 'is_committee', 'is_active', 'access_until'])
            ->withTimestamps();
    }

    /**
     * The ensembles where the user's membership gives access: it is active
     * and any access until date has not passed.
     *
     * @return BelongsToMany<Ensemble, $this, Membership, 'membership'>
     */
    public function activeEnsembles(): BelongsToMany
    {
        return $this->ensembles()->where(Membership::givesAccess());
    }

    /**
     * The ensemble the user is currently working in, as stored. Use
     * currentEnsemble() to read it, since this may be out of date.
     *
     * @return BelongsTo<Ensemble, $this>
     */
    public function activeEnsemble(): BelongsTo
    {
        return $this->belongsTo(Ensemble::class, 'active_ensemble_id');
    }

    /**
     * The ensemble the user is currently working in. If none is set, or
     * the user is no longer an active member of it, the ensemble they
     * joined first (among active memberships) becomes active instead.
     * Null when they have no active membership.
     */
    public function currentEnsemble(): ?Ensemble
    {
        $ensembles = $this->activeEnsembles()
            ->orderBy('ensemble_user.created_at')
            ->orderBy('ensembles.id');

        if ($this->active_ensemble_id !== null) {
            $active = (clone $ensembles)->where('ensembles.id', $this->active_ensemble_id)->first();

            if ($active !== null) {
                return $active;
            }
        }

        $fallback = $ensembles->first();

        if ($this->active_ensemble_id !== $fallback?->id) {
            $this->forceFill(['active_ensemble_id' => $fallback?->id])->save();
        }

        return $fallback;
    }

    /**
     * Make one of the user's ensembles the one they are working in.
     */
    public function switchEnsemble(Ensemble $ensemble): void
    {
        $this->forceFill(['active_ensemble_id' => $ensemble->id])->save();
    }

    /**
     * Whether the user is the only active admin of at least one ensemble.
     */
    public function isLastAdminOfAnEnsemble(): bool
    {
        return $this->activeEnsembles()
            ->wherePivot('seclevel', SecLevel::Admin->value)
            ->whereDoesntHave('users', fn ($query) => $query
                ->where('users.id', '!=', $this->id)
                ->where('ensemble_user.seclevel', SecLevel::Admin->value)
                ->where('ensemble_user.is_active', true))
            ->exists();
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
