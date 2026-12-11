<?php

use App\Models\Ensemble;
use App\Models\Note;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Note')] class extends Component {
    public ?Ensemble $ensemble = null;

    public ?Note $note = null;

    /**
     * Only admins and moderators of the ensemble the note belongs to get in.
     */
    public function mount(Note $note): void
    {
        $ensemble = Auth::user()->currentEnsemble();

        if ($ensemble === null) {
            $this->redirectRoute('dashboard');

            return;
        }

        abort_unless(Gate::allows('viewAdmin', $ensemble), 404);
        abort_unless((int) $note->ensemble_id === (int) $ensemble->id, 404);

        $this->ensemble = $ensemble;
        $this->note = $note->load('author', 'editor');
    }

    /**
     * Pin the note to the top of the list, or unpin it. Any admin or moderator can.
     */
    public function togglePin(): void
    {
        abort_unless(Gate::allows('viewAdmin', $this->ensemble), 404);
        abort_unless((int) $this->note->ensemble_id === (int) $this->ensemble->id, 404);

        DB::transaction(function () {
            $this->note->is_pinned = ! $this->note->is_pinned;
            $this->note->timestamps = false;
            $this->note->save();
            $this->note->timestamps = true;

            activity('notes')
                ->performedOn($this->note)
                ->causedBy(Auth::user())
                ->event($this->note->is_pinned ? 'pinned' : 'unpinned')
                ->log($this->note->is_pinned ? 'Pinned a note' : 'Unpinned a note');
        });
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::admin.layout :ensemble="$ensemble" tab="notes" :heading="$note->title">
            <x-slot:action>
                <div class="flex gap-2">
                    <flux:button wire:click="togglePin" icon="map-pin" data-test="pin-note-button">{{ $note->is_pinned ? __('Unpin') : __('Pin to top') }}</flux:button>
                    <flux:button :href="route('admin.notes.edit', $note)" icon="pencil" wire:navigate data-test="edit-note-button">{{ __('Edit') }}</flux:button>
                </div>
            </x-slot:action>

            @if (filled($note->body))
                <div class="text-base whitespace-pre-line text-zinc-700 dark:text-zinc-200" data-test="note-body">{{ $note->body }}</div>
            @else
                <flux:text class="text-base">{{ __('Nothing written yet.') }}</flux:text>
            @endif

            <flux:text class="mt-6 text-xs" data-test="note-byline">
                {{ __('Written by :name on :date.', ['name' => $note->author?->name ?? __('someone who has left'), 'date' => \App\Support\Display::date($note->created_at->copy()->timezone($ensemble->timezone))]) }}
                @if ($note->updated_at->ne($note->created_at))
                    {{ __('Last changed by :name on :date.', ['name' => $note->editor?->name ?? __('someone who has left'), 'date' => \App\Support\Display::date($note->updated_at->copy()->timezone($ensemble->timezone))]) }}
                @endif
            </flux:text>

            <div class="mt-8">
                <flux:button :href="route('admin.notes')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to notes') }}</flux:button>
            </div>
        </x-pages::admin.layout>
    @endif
</section>
