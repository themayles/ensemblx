<?php

use App\Models\Group;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Change group details')] class extends Component {
    public Group $group;

    public string $name = '';
    public string $description = '';
    public bool $is_public = true;

    /**
     * Admins and moderators of the ensemble being looked at can change a group.
     */
    public function mount(Group $group): void
    {
        abort_unless($group->ensemble_id === Auth::user()->currentEnsemble()?->id, 404);
        abort_unless(Gate::allows('view', $group), 404);
        Gate::authorize('update', $group);

        $this->group = $group;
        $this->name = $group->name;
        $this->description = $group->description ?? '';
        $this->is_public = $group->is_public;
    }

    public function save(): void
    {
        Gate::authorize('update', $this->group);

        $validated = $this->validate(Group::rules($this->group->ensemble, $this->group), attributes: Group::attributes());

        DB::transaction(function () use ($validated) {
            $this->group->fill([
                'name' => $validated['name'],
                'description' => filled($validated['description']) ? $validated['description'] : null,
                'is_public' => $validated['is_public'],
            ]);

            $changes = $this->group->getDirty();
            $before = array_intersect_key($this->group->getOriginal(), $changes);

            $this->group->save();

            if ($changes !== []) {
                activity('groups')
                    ->performedOn($this->group)
                    ->causedBy(Auth::user())
                    ->event('updated')
                    ->withProperties(['old' => $before, 'attributes' => $changes])
                    ->log('Changed the group details');
            }
        });

        $this->redirectRoute('ensemble.groups.show', $this->group, navigate: true);
    }

    public function delete(): void
    {
        Gate::authorize('delete', $this->group);

        DB::transaction(function () {
            activity('groups')
                ->performedOn($this->group)
                ->causedBy(Auth::user())
                ->event('deleted')
                ->withProperties([
                    ...$this->group->only(['ensemble_id', 'name', 'description', 'is_public']),
                    'membership_ids' => $this->group->memberships()->pluck('ensemble_user.id')->all(),
                ])
                ->log('Deleted the group');

            $this->group->delete();
        });

        $this->redirectRoute('ensemble.groups', navigate: true);
    }
}; ?>

<div class="mx-auto max-w-2xl space-y-8">
    <div>
        <flux:heading size="xl" level="1" class="text-2xl! font-extrabold! tracking-tight! sm:text-3xl!">{{ __('Change group details') }}</flux:heading>
        <flux:text class="mt-2 text-lg">{{ $group->name }}</flux:text>
    </div>

    <div class="rounded-3xl border border-zinc-200/70 bg-white p-8 shadow-sm sm:p-10 dark:border-zinc-800 dark:bg-zinc-800">
        <form wire:submit="save" class="flex flex-col gap-6">
            @include('pages.ensemble.groups.form-fields')

            <div class="flex flex-col gap-3">
                <flux:button type="submit" variant="primary" class="w-full" data-test="save-group-button">
                    {{ __('Save') }}
                </flux:button>

                <flux:button :href="route('ensemble.groups.show', $group)" variant="ghost" class="w-full" wire:navigate>
                    {{ __('Never mind') }}
                </flux:button>
            </div>
        </form>
    </div>

    @can('delete', $group)
        <div class="text-center">
            <flux:button
                variant="ghost"
                size="sm"
                class="text-red-700! dark:text-red-400!"
                wire:click="delete"
                wire:confirm="{{ __('Delete :name? The people in it stay in the :ensemble.', ['name' => $group->name, 'ensemble' => $group->ensemble->word()]) }}"
                data-test="delete-group-button"
            >
                {{ __('Delete this group') }}
            </flux:button>
        </div>
    @endcan
</div>
