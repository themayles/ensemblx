<?php

namespace App\Models;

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
     * The groups in an ensemble that one person is allowed to see, A to Z.
     *
     * @return Builder<Group>
     */
    public static function visibleTo(Membership $membership): Builder
    {
        $query = Group::query()
            ->where('ensemble_id', $membership->ensemble_id)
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
