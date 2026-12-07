<?php

namespace App\Models;

use App\Enums\SecLevel;
use App\Exceptions\LastAdminException;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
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
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property bool $is_super_admin
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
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
            ->withPivot(['seclevel', 'is_committee'])
            ->withTimestamps();
    }

    /**
     * The ensembles whose Admin section the user may use, as Admin or Moderator.
     *
     * @return BelongsToMany<Ensemble, $this, Membership, 'membership'>
     */
    public function administeredEnsembles(): BelongsToMany
    {
        return $this->ensembles()
            ->wherePivotIn('seclevel', [SecLevel::Admin->value, SecLevel::Moderator->value])
            ->orderBy('name');
    }

    /**
     * Whether the user is Admin of at least one ensemble.
     */
    public function isAdminOfAnEnsemble(): bool
    {
        return $this->ensembles()
            ->wherePivot('seclevel', SecLevel::Admin->value)
            ->exists();
    }

    /**
     * Whether the user is the only admin of at least one ensemble.
     */
    public function isLastAdminOfAnEnsemble(): bool
    {
        return $this->ensembles()
            ->wherePivot('seclevel', SecLevel::Admin->value)
            ->whereDoesntHave('users', fn ($query) => $query
                ->where('users.id', '!=', $this->id)
                ->where('ensemble_user.seclevel', SecLevel::Admin->value))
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
