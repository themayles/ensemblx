<?php

use App\Models\Ensemble;
use App\Models\Note;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Edit note')] class extends Component {
    public ?Ensemble $ensemble = null;

    public ?Note $note = null;

    public string $title = '';

    public string $body = '';

    /**
     * Any admin or moderator of the ensemble the note belongs to can change it.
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
        $this->note = $note;
        $this->title = $note->title;
        $this->body = $note->body ?? '';
    }

    public function save(): void
    {
        abort_unless(Gate::allows('viewAdmin', $this->ensemble), 404);
        abort_unless((int) $this->note->ensemble_id === (int) $this->ensemble->id, 404);

        $validated = $this->validate(Note::rules(), attributes: Note::attributes());

        DB::transaction(function () use ($validated) {
            $old = $this->note->only(['title', 'body']);

            $this->note->fill([
                'title' => $validated['title'],
                'body' => filled($validated['body']) ? $validated['body'] : null,
            ]);

            if (! $this->note->isDirty()) {
                return;
            }

            $this->note->updated_by = Auth::id();
            $this->note->save();

            activity('notes')
                ->performedOn($this->note)
                ->causedBy(Auth::user())
                ->event('updated')
                ->withProperties(['old' => $old, 'attributes' => $this->note->only(['title', 'body'])])
                ->log('Changed a note');
        });

        $this->redirectRoute('admin.notes.show', $this->note, navigate: true);
    }
}; ?>

<div class="mx-auto max-w-2xl space-y-8">
    @if ($ensemble)
        <div>
            <flux:heading size="xl" level="1" class="text-2xl! font-black! tracking-tight! sm:text-3xl!">{{ __('Edit note') }}</flux:heading>
        </div>

        <div class="rounded-3xl border border-zinc-200/70 bg-white p-8 shadow-sm sm:p-10 dark:border-zinc-800 dark:bg-zinc-800">
            <form wire:submit="save" class="flex flex-col gap-6">
                @include('pages.admin.notes.form-fields')

                <div class="flex flex-col gap-3">
                    <flux:button type="submit" variant="primary" class="w-full" data-test="save-note-button">{{ __('Save changes') }}</flux:button>
                    <flux:button :href="route('admin.notes.show', $note)" variant="ghost" class="w-full" wire:navigate>{{ __('Not now') }}</flux:button>
                </div>
            </form>
        </div>
    @endif
</div>
