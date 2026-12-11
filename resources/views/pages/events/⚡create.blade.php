<?php

use App\Actions\Events\SaveEvent;
use App\Livewire\Concerns\EventFields;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Add an event')] class extends Component {
    use EventFields;

    public Ensemble $ensemble;

    /**
     * Only admins and moderators of the ensemble being looked at can add an event.
     * All Members is ticked to start with.
     */
    public function mount(): void
    {
        $ensemble = Auth::user()->currentEnsemble();

        abort_if($ensemble === null, 404);

        Gate::authorize('create', [Event::class, $ensemble]);

        $this->ensemble = $ensemble;

        $allMembers = $ensemble->groups()->where('is_all_members', true)->value('id');

        if ($allMembers !== null) {
            $this->group_ids = [(string) $allMembers];
        }
    }

    /**
     * @return Collection<int, Group>
     */
    #[Computed]
    public function groups(): Collection
    {
        return $this->ensemble->groups()->orderByDesc('is_all_members')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function people(): Collection
    {
        return $this->ensemble->users()->orderBy('first_name')->orderBy('last_name')->get();
    }

    public function create(SaveEvent $save): void
    {
        Gate::authorize('create', [Event::class, $this->ensemble]);

        $event = $save->handle($this->ensemble, null, $this->checkEvent($this->ensemble), Auth::user());

        $this->redirectRoute('events.show', $event, navigate: true);
    }
}; ?>

<div class="mx-auto max-w-2xl space-y-8">
    <div>
        <flux:heading size="xl" level="1" class="text-2xl! font-black! tracking-tight! sm:text-3xl!">{{ __('Add an event') }}</flux:heading>
        <flux:text class="mt-2 text-lg">{{ __('Fill in the basics. Everyone it\'s for will see it in their events.') }}</flux:text>
    </div>

    <div class="rounded-3xl border border-zinc-200/70 bg-white p-8 shadow-sm sm:p-10 dark:border-zinc-800 dark:bg-zinc-800">
        <form wire:submit="create" class="flex flex-col gap-6">
            @include('pages.events.form-fields')

            <div class="flex flex-col gap-3">
                <flux:button type="submit" variant="primary" class="w-full" data-test="create-event-button">
                    {{ __('Add the event') }}
                </flux:button>

                <flux:button :href="route('events')" variant="ghost" class="w-full" wire:navigate>
                    {{ __('Not now') }}
                </flux:button>
            </div>
        </form>
    </div>
</div>
