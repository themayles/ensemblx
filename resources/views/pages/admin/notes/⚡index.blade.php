<?php

use App\Models\Ensemble;
use App\Models\Note;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Notes')] class extends Component {
    public ?Ensemble $ensemble = null;

    /**
     * Only admins and moderators of the ensemble being looked at get in.
     */
    public function mount(): void
    {
        $ensemble = Auth::user()->currentEnsemble();

        if ($ensemble === null) {
            $this->redirectRoute('dashboard');

            return;
        }

        abort_unless(Gate::allows('viewAdmin', $ensemble), 404);

        $this->ensemble = $ensemble;
    }

    /**
     * Every note: pinned ones first, then most recently changed first.
     *
     * @return Collection<int, Note>
     */
    #[Computed]
    public function notes(): Collection
    {
        return $this->ensemble->notes()->with('editor')->orderByDesc('is_pinned')->latest('updated_at')->latest('id')->get();
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::admin.layout :ensemble="$ensemble" tab="notes" :heading="__('Notes')" :subheading="__('Thoughts and lists, shared by the admins and moderators.')">
            <x-slot:action>
                <flux:button :href="route('admin.notes.create')" variant="primary" icon="pencil-square" wire:navigate data-test="write-note-button">
                    {{ __('Write a note') }}
                </flux:button>
            </x-slot:action>

            @if ($this->notes->isEmpty())
                <flux:text class="text-base" data-test="no-notes">{{ __('No notes yet. Jot down your first idea or list.') }}</flux:text>
            @else
                <div class="grid gap-4 sm:grid-cols-2" data-test="notes">
                    @foreach ($this->notes as $note)
                        <a href="{{ route('admin.notes.show', $note) }}" wire:navigate wire:key="note-{{ $note->id }}" class="flex flex-col rounded-2xl border border-zinc-200/70 bg-white p-5 shadow-sm transition hover:border-accent hover:shadow dark:border-zinc-700 dark:bg-zinc-800" data-test="note">
                            <span class="flex items-start justify-between gap-2">
                                <span class="font-bold text-zinc-800 dark:text-white">{{ $note->title }}</span>
                                @if ($note->is_pinned)
                                    <flux:badge size="sm" color="orange" icon="map-pin" data-test="pinned-badge">{{ __('Pinned') }}</flux:badge>
                                @endif
                            </span>
                            @if (filled($note->body))
                                <span class="mt-2 line-clamp-3 text-sm whitespace-pre-line text-zinc-600 dark:text-zinc-300">{{ $note->body }}</span>
                            @endif
                            <span class="mt-3 text-xs text-zinc-400 dark:text-zinc-500">
                                {{ $note->editor ? __('Changed :date by :name', ['date' => \App\Support\Display::date($note->updated_at->copy()->timezone($ensemble->timezone)), 'name' => $note->editor->first_name]) : __('Changed :date', ['date' => \App\Support\Display::date($note->updated_at->copy()->timezone($ensemble->timezone))]) }}
                            </span>
                        </a>
                    @endforeach
                </div>
            @endif
        </x-pages::admin.layout>
    @endif
</section>
