<?php

namespace App\Models;

use App\Enums\EnsembleType;
use App\Enums\Role;
use Database\Factories\EnsembleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string|null $short_name
 * @property EnsembleType $type
 * @property string|null $type_other
 * @property string $town
 * @property string $state
 * @property int|null $contact_membership_id
 * @property string|null $email
 * @property string $timezone
 * @property string|null $rehearsal_address
 * @property string|null $logo_path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Membership $membership
 * @property-read Membership|null $contactMembership
 * @property int|null $musical_director_membership_id
 * @property string|null $musical_director_name
 * @property-read Membership|null $musicalDirectorMembership
 */
#[Fillable(['name', 'short_name', 'type', 'type_other', 'town', 'state', 'contact_membership_id', 'musical_director_membership_id', 'musical_director_name', 'email', 'timezone', 'rehearsal_address', 'logo_path'])]
class Ensemble extends Model
{
    /** @use HasFactory<EnsembleFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'state' => 'VIC',
        'timezone' => 'Australia/Melbourne',
    ];

    /**
     * Fill in a short name from the initials when an ensemble starts without one.
     */
    protected static function booted(): void
    {
        static::creating(function (Ensemble $ensemble) {
            if (blank($ensemble->short_name)) {
                $ensemble->short_name = self::shortNameFor($ensemble->name);
            }
        });
    }

    /**
     * A short name made from the first letter of each word, up to 8 letters.
     * Bendigo Big Band becomes BBB. A one word name keeps its first 8 letters.
     */
    public static function shortNameFor(string $name): string
    {
        $words = preg_split('/[^\pL\pN]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($words) === 1) {
            return Str::substr($words[0], 0, 8);
        }

        $initials = collect($words)->map(fn (string $word) => Str::upper(Str::substr($word, 0, 1)))->implode('');

        return Str::substr($initials, 0, 8);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => EnsembleType::class,
        ];
    }

    /**
     * @return BelongsToMany<User, $this, Membership, 'membership'>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(Membership::class)
            ->as('membership')
            ->withPivot('id', 'role', 'access_until', 'primary_instrument', 'instrument_other', 'photo_path')
            ->withTimestamps();
    }

    /**
     * @return HasMany<Group, $this>
     */
    public function groups(): HasMany
    {
        return $this->hasMany(Group::class);
    }

    /**
     * Invitations sent out and not used yet.
     *
     * @return HasMany<Invitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    /**
     * Notes the admins and moderators share.
     *
     * @return HasMany<Note, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    /**
     * Funny things people in the ensemble said.
     *
     * @return HasMany<Quote, $this>
     */
    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    /**
     * The membership of the person picked as the ensemble's contact.
     *
     * @return BelongsTo<Membership, $this>
     */
    public function contactMembership(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'contact_membership_id');
    }

    /**
     * Who to contact about the ensemble: the person picked, or, when nobody
     * is picked or they have left, the admin who has been in it longest.
     */
    public function contactPerson(): ?User
    {
        $picked = $this->contactMembership;

        if ($picked !== null && (int) $picked->ensemble_id === (int) $this->id) {
            return $picked->user;
        }

        return $this->users()
            ->wherePivot('role', Role::Admin->value)
            ->orderByPivot('created_at')
            ->orderByPivot('id')
            ->first();
    }

    /**
     * The membership of the person picked as the Musical Director, when they are in the app.
     *
     * @return BelongsTo<Membership, $this>
     */
    public function musicalDirectorMembership(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'musical_director_membership_id');
    }

    /**
     * The Musical Director when they are a member here. Nobody is filled in
     * for them when they leave: it is only a label.
     */
    public function musicalDirector(): ?User
    {
        $picked = $this->musicalDirectorMembership;

        return $picked !== null && (int) $picked->ensemble_id === (int) $this->id ? $picked->user : null;
    }

    /**
     * The Musical Director's name: a member's, or one typed in for someone not in the app.
     */
    public function musicalDirectorName(): ?string
    {
        $director = $this->musicalDirector();

        if ($director !== null) {
            return $director->name;
        }

        return filled($this->musical_director_name) ? $this->musical_director_name : null;
    }

    /**
     * The word the app uses for this ensemble, such as "band" or "choir".
     */
    public function word(): string
    {
        return $this->type->word();
    }

    /**
     * The web address of the ensemble's logo, or null when it has none.
     */
    public function logoUrl(): ?string
    {
        return $this->logo_path !== null ? Storage::disk('public')->url($this->logo_path) : null;
    }
}
