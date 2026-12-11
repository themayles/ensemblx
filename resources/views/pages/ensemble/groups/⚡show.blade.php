<?php

use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Group')] class extends Component {
    public Group $group;

    /** @var array<int, string> Membership ids ticked in the "Add people" list. */
    public array $selected = [];

    /**
     * Groups open only inside the ensemble being looked at, and only for
     * people allowed to see them. Anyone else gets "not found".
     */
    public function mount(Group $group): void
    {
        abort_unless($group->ensemble_id === Auth::user()->currentEnsemble()?->id, 404);
        abort_unless(Gate::allows('view', $group), 404);

        $this->group = $group;
    }

    /**
     * Memberships in this group, as people with their membership attached, A to Z.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function people(): Collection
    {
        return $this->group->ensemble->users()
            ->wherePivotIn('id', $this->group->memberships()->pluck('ensemble_user.id'))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
    }

    /**
     * Everyone in the ensemble who is not in this group yet, A to Z.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function others(): Collection
    {
        return $this->group->ensemble->users()
            ->wherePivotNotIn('id', $this->group->memberships()->pluck('ensemble_user.id'))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
    }

    public function addPeople(): void
    {
        Gate::authorize('update', $this->group);

        $this->validate(['selected' => ['required', 'array', 'min:1']], [
            'selected.required' => __('Tick at least one person to add.'),
            'selected.min' => __('Tick at least one person to add.'),
        ]);

        $memberships = Membership::query()
            ->where('ensemble_id', $this->group->ensemble_id)
            ->whereIn('id', array_map('intval', $this->selected))
            ->whereDoesntHave('groups', fn ($query) => $query->whereKey($this->group->id))
            ->with('user')
            ->get();

        DB::transaction(function () use ($memberships) {
            foreach ($memberships as $membership) {
                $this->group->memberships()->attach($membership->id);

                activity('groups')
                    ->performedOn($this->group)
                    ->causedBy(Auth::user())
                    ->event('member-added')
                    ->withProperties(['membership_id' => $membership->id, 'user_id' => $membership->user_id])
                    ->log('Added '.$membership->user->name.' to the group');
            }
        });

        $this->selected = [];
        unset($this->people, $this->others);
    }

    public function removePerson(int $membershipId): void
    {
        Gate::authorize('update', $this->group);

        $membership = $this->group->memberships()->with('user')->whereKey($membershipId)->first();

        if ($membership === null) {
            return;
        }

        DB::transaction(function () use ($membership) {
            $this->group->memberships()->detach($membership->id);

            activity('groups')
                ->performedOn($this->group)
                ->causedBy(Auth::user())
                ->event('member-removed')
                ->withProperties(['membership_id' => $membership->id, 'user_id' => $membership->user_id])
                ->log('Took '.$membership->user->name.' out of the group');
        });

        unset($this->people, $this->others);
    }
}; ?>

<section class="w-full">
    <x-pages::ensemble.layout :ensemble="$group->ensemble" tab="groups" :heading="$group->name">
        <x-slot:action>
            @can('update', $group)
                <flux:button :href="route('ensemble.groups.edit', $group)" variant="ghost" icon="pencil-square" wire:navigate data-test="edit-group-button">
                    {{ __('Change details') }}
                </flux:button>
            @endcan
        </x-slot:action>

        @if ($group->description)
            <flux:text class="-mt-4 mb-2 text-base" data-test="group-description">{{ $group->description }}</flux:text>
        @endif

        @if ($group->is_all_members)
            <flux:text class="mb-2 flex items-center gap-1 text-sm" data-test="automatic-note">
                <flux:icon.sparkles variant="micro" />
                {{ __('This group looks after itself. Everyone except guests are added when they join the :ensemble.', ['ensemble' => $group->ensemble->word()]) }}
            </flux:text>
        @endif

        @unless ($group->is_public)
            <flux:text class="mb-2 flex items-center gap-1 text-sm" data-test="private-note">
                <flux:icon.lock-closed variant="micro" />
                {{ __('Private: only admins, moderators and the people in this group can see it.') }}
            </flux:text>
        @endunless

        @if ($this->people->isEmpty())
            <div class="py-8 text-center" data-test="nobody-yet">
                <flux:heading size="lg" level="3" class="font-bold!">{{ __('Nobody in here yet.') }}</flux:heading>
                @can('update', $group)
                    <flux:text class="mt-2 text-base">{{ __('Tick people below to add them.') }}</flux:text>
                @endcan
            </div>
        @else
            <ul class="divide-y divide-zinc-200/70 dark:divide-zinc-700" data-test="group-people">
                @foreach ($this->people as $person)
                    <li class="flex items-center justify-between gap-4 py-3" wire:key="person-{{ $person->membership->id }}" data-test="group-person">
                        <span class="flex min-w-0 items-center gap-3">
                            <x-member-photo :name="$person->name" :url="$person->membership->photoUrl()" />
                            <span class="truncate text-sm text-zinc-700 dark:text-zinc-200">{{ $person->name }}</span>
                        </span>

                        @can('update', $group)
                            <flux:button
                                size="sm"
                                variant="ghost"
                                wire:click="removePerson({{ $person->membership->id }})"
                                data-test="remove-person"
                            >
                                {{ __('Remove') }}
                            </flux:button>
                        @endcan
                    </li>
                @endforeach
            </ul>
        @endif

        @can('update', $group)
            @if ($this->others->isNotEmpty())
                <form wire:submit="addPeople" class="mt-10 rounded-2xl bg-zinc-50 p-6 dark:bg-zinc-900/40" data-test="add-people">
                    <flux:heading size="lg" level="3" class="font-bold!">{{ __('Add people') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Everyone in the :ensemble who isn\'t in this group yet.', ['ensemble' => $group->ensemble->word()]) }}</flux:text>

                    <div class="mt-4 space-y-3">
                        @foreach ($this->others as $other)
                            <flux:checkbox
                                wire:key="other-{{ $other->membership->id }}"
                                wire:model="selected"
                                :value="(string) $other->membership->id"
                                :label="$other->name"
                            />
                        @endforeach
                    </div>

                    <flux:error name="selected" />

                    <flux:button type="submit" variant="primary" class="mt-6" data-test="add-people-button">
                        {{ __('Add to group') }}
                    </flux:button>
                </form>
            @endif
        @endcan
    </x-pages::ensemble.layout>

    @can('create', [\App\Models\Group::class, $group->ensemble])
        <div class="mt-6 text-center">
            <flux:link :href="route('ensemble.groups.create')" variant="subtle" class="text-sm" wire:navigate data-test="start-another-group">
                {{ __('Start a group') }}
            </flux:link>
        </div>
    @endcan
</section>
