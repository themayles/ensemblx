<?php

use App\Models\Ensemble;
use App\Models\Group;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Start a group')] class extends Component {
    public Ensemble $ensemble;

    public string $name = '';
    public string $description = '';
    public bool $is_public = true;

    /**
     * Only admins and moderators of the ensemble being looked at can start a group.
     */
    public function mount(): void
    {
        $ensemble = Auth::user()->currentEnsemble();

        abort_if($ensemble === null, 404);

        Gate::authorize('create', [Group::class, $ensemble]);

        $this->ensemble = $ensemble;
    }

    public function create(): void
    {
        Gate::authorize('create', [Group::class, $this->ensemble]);

        $validated = $this->validate(Group::rules($this->ensemble), attributes: Group::attributes());

        $group = DB::transaction(function () use ($validated) {
            $group = $this->ensemble->groups()->create([
                'name' => $validated['name'],
                'description' => filled($validated['description']) ? $validated['description'] : null,
                'is_public' => $validated['is_public'],
            ]);

            activity('groups')
                ->performedOn($group)
                ->causedBy(Auth::user())
                ->event('created')
                ->withProperties($group->only(['ensemble_id', 'name', 'description', 'is_public']))
                ->log('Started the group');

            return $group;
        });

        $this->redirectRoute('ensemble.groups.show', $group, navigate: true);
    }
}; ?>

<div class="mx-auto max-w-2xl space-y-8">
    <div>
        <flux:heading size="xl" level="1" class="text-2xl! font-extrabold! tracking-tight! sm:text-3xl!">{{ __('Start a group') }}</flux:heading>
        <flux:text class="mt-2 text-lg">{{ __('Give it a name, then you can add people to it.') }}</flux:text>
    </div>

    <div class="rounded-3xl border border-zinc-200/70 bg-white p-8 shadow-sm sm:p-10 dark:border-zinc-800 dark:bg-zinc-800">
        <form wire:submit="create" class="flex flex-col gap-6">
            @include('pages.ensemble.groups.form-fields')

            <div class="flex flex-col gap-3">
                <flux:button type="submit" variant="primary" class="w-full" data-test="create-group-button">
                    {{ __('Start the group') }}
                </flux:button>

                <flux:button :href="route('ensemble.groups')" variant="ghost" class="w-full" wire:navigate>
                    {{ __('Not now') }}
                </flux:button>
            </div>
        </form>
    </div>
</div>
