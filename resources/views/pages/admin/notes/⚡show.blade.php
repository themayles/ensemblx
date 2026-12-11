<?php

use App\Models\Ensemble;
use App\Models\Note;
use Illuminate\Support\Facades\Auth;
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
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::admin.layout :ensemble="$ensemble" tab="notes" :heading="$note->title">
            <x-slot:action>
                <flux:button :href="route('admin.notes.edit', $note)" icon="pencil" wire:navigate data-test="edit-note-button">{{ __('Edit') }}</flux:button>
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
