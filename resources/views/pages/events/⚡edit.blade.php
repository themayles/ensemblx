<?php

use App\Actions\Events\SaveEvent;
use App\Livewire\Concerns\EventFields;
use App\Models\Event;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Change event')] class extends Component {
    use EventFields;

    public Event $event;

    /**
     * Admins and moderators of the ensemble being looked at can change an event.
     */
    public function mount(Event $event): void
    {
        abort_unless($event->ensemble_id === Auth::user()->currentEnsemble()?->id, 404);
        abort_unless(Gate::allows('view', $event), 404);
        Gate::authorize('update', $event);

        $this->event = $event;
        $this->fillFromEvent($event);
    }

    /**
     * @return Collection<int, Group>
     */
    #[Computed]
    public function groups(): Collection
    {
        return $this->event->ensemble->groups()->orderByDesc('is_all_members')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function people(): Collection
    {
        return $this->event->ensemble->users()->orderBy('first_name')->orderBy('last_name')->get();
    }

    public function save(SaveEvent $save): void
    {
        Gate::authorize('update', $this->event);

        $save->handle($this->event->ensemble, $this->event, $this->checkEvent($this->event->ensemble), Auth::user());

        $this->redirectRoute('events.show', $this->event, navigate: true);
    }

    public function delete(): void
    {
        Gate::authorize('delete', $this->event);

        DB::transaction(function () {
            activity('events')
                ->performedOn($this->event)
                ->causedBy(Auth::user())
                ->event('deleted')
                ->withProperties([
                    ...$this->event->only(['ensemble_id', 'title', 'place', 'uniform', 'notes']),
                    'status' => $this->event->status->value,
                    'type' => $this->event->type->value,
                    'date' => $this->event->date->toDateString(),
                    'start_time' => $this->event->start_time,
                    'group_ids' => $this->event->groups()->pluck('groups.id')->all(),
                    'membership_ids' => $this->event->memberships()->pluck('ensemble_user.id')->all(),
                ])
                ->log('Deleted the event');

            $this->event->delete();
        });

        $this->redirectRoute('events', navigate: true);
    }
}; ?>

<div class="mx-auto max-w-2xl space-y-8">
    <div>
        <flux:heading size="xl" level="1" class="text-2xl! font-black! tracking-tight! sm:text-3xl!">{{ __('Change event') }}</flux:heading>
        <flux:text class="mt-2 text-lg">{{ $event->title }}</flux:text>
    </div>

    <div class="rounded-3xl border border-zinc-200/70 bg-white p-5 shadow-sm sm:p-10 dark:border-zinc-800 dark:bg-zinc-800">
        <form wire:submit="save" class="flex flex-col gap-6">
            @include('pages.events.form-fields', ['ensemble' => $event->ensemble])

            <div class="flex flex-col gap-3">
                <flux:button type="submit" variant="primary" class="w-full" data-test="save-event-button">
                    {{ __('Save') }}
                </flux:button>

                <flux:button :href="route('events.show', $event)" variant="ghost" class="w-full" wire:navigate>
                    {{ __('Never mind') }}
                </flux:button>
            </div>
        </form>
    </div>

    <div class="text-center">
        @can('delete', $event)
            <flux:button
                variant="ghost"
                size="sm"
                class="text-red-700! dark:text-red-400!"
                wire:click="delete"
                wire:confirm="{{ __('Delete :title? It will be gone for everyone. To call it off instead, set its status to Cancelled.', ['title' => $event->title]) }}"
                data-test="delete-event-button"
            >
                {{ __('Delete this event') }}
            </flux:button>
        @else
            <flux:text class="text-sm" data-test="cancel-hint">{{ __('To call this event off, set its status to Cancelled. Only admins can delete events.') }}</flux:text>
        @endcan
    </div>
</div>
