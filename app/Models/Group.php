<?php

namespace App\Models;

use App\Support\Maestro;
use Database\Factories\GroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * A set of people within one ensemble, such as a section or the committee.
 *
 * @property int $id
 * @property int $ensemble_id
 * @property string $name
 * @property string|null $description
 * @property bool $is_public
 * @property bool $is_all_members
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Ensemble $ensemble
 */
#[Fillable(['name', 'description', 'is_public'])]
class Group extends Model
{
    /** @use HasFactory<GroupFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'is_all_members' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Ensemble, $this>
     */
    public function ensemble(): BelongsTo
    {
        return $this->belongsTo(Ensemble::class);
    }

    /**
     * The memberships (people in the ensemble) that are in this group.
     *
     * @return BelongsToMany<Membership, $this>
     */
    public function memberships(): BelongsToMany
    {
        return $this->belongsToMany(Membership::class, 'group_membership', 'group_id', 'membership_id')
            ->withTimestamps();
    }

    /**
     * Give a new ensemble its All Members group, with everyone already in it
     * who belongs there. People joining later are added automatically.
     */
    public static function createAllMembersFor(Ensemble $ensemble): Group
    {
        $group = new Group([
            'name' => __('All Members'),
            'description' => null,
            'is_public' => true,
        ]);
        $group->is_all_members = true;
        $group->ensemble()->associate($ensemble);
        $group->save();

        $memberships = Membership::query()->where('ensemble_id', $ensemble->id)->get()
            ->filter(fn (Membership $membership) => $membership->role->belongsInAllMembers());

        $group->memberships()->attach($memberships->modelKeys());

        return $group;
    }

    /**
     * Put a membership in, or take it out of, its ensemble's All Members group,
     * depending on the person's role.
     */
    public static function syncAllMembers(Membership $membership): void
    {
        $group = Group::query()
            ->where('ensemble_id', $membership->ensemble_id)
            ->where('is_all_members', true)
            ->first();

        if ($group === null) {
            return;
        }

        $isIn = $group->memberships()->whereKey($membership->id)->exists();
        $belongs = $membership->role->belongsInAllMembers();

        if ($belongs && ! $isIn) {
            $group->memberships()->attach($membership->id);
            $event = 'member-added';
            $description = 'Joined automatically';
        } elseif (! $belongs && $isIn) {
            $group->memberships()->detach($membership->id);
            $event = 'member-removed';
            $description = 'Left automatically';
        } else {
            return;
        }

        // The app does this by itself, so it is credited to Maestro, not whoever is signed in.
        Maestro::claim(activity('groups')
            ->performedOn($group)
            ->event($event)
            ->withProperties(['membership_id' => $membership->id, 'user_id' => $membership->user_id])
            ->log($description));
    }

    /**
     * The groups in an ensemble that one person is allowed to see:
     * All Members first, then the rest A to Z.
     *
     * @return Builder<Group>
     */
    public static function visibleTo(Membership $membership): Builder
    {
        $query = Group::query()
            ->where('ensemble_id', $membership->ensemble_id)
            ->orderByDesc('is_all_members')
            ->orderBy('name');

        if ($membership->role->canEditGroups()) {
            return $query;
        }

        return $query->where(function ($query) use ($membership) {
            $query->where('is_public', true)
                ->orWhereHas('memberships', fn ($q) => $q->whereKey($membership->id));
        });
    }

    /**
     * The rules for a group's details. Names are unique within an ensemble.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(Ensemble $ensemble, ?Group $ignore = null): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('groups', 'name')
                    ->where('ensemble_id', $ensemble->id)
                    ->ignore($ignore?->id),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_public' => ['boolean'],
        ];
    }

    /**
     * Friendly names for the fields in error messages.
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'name' => __('group name'),
            'description' => __('what the group is for'),
        ];
    }
}
