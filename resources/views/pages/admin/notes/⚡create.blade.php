<?php

use App\Models\Ensemble;
use App\Models\Note;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Write a note')] class extends Component {
    public ?Ensemble $ensemble = null;

    public string $title = '';

    public string $body = '';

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

    public function save(): void
    {
        abort_unless(Gate::allows('viewAdmin', $this->ensemble), 404);

        $validated = $this->validate(Note::rules(), attributes: Note::attributes());

        $note = DB::transaction(function () use ($validated) {
            $note = new Note([
                'title' => $validated['title'],
                'body' => filled($validated['body']) ? $validated['body'] : null,
            ]);
            $note->ensemble_id = $this->ensemble->id;
            $note->created_by = Auth::id();
            $note->updated_by = Auth::id();
            $note->save();

            activity('notes')
                ->performedOn($note)
                ->causedBy(Auth::user())
                ->event('created')
                ->withProperties($note->only(['ensemble_id', 'title']))
                ->log('Wrote a note');

            return $note;
        });

        $this->redirectRoute('admin.notes.show', $note, navigate: true);
    }
}; ?>

<div class="mx-auto max-w-2xl space-y-8">
    @if ($ensemble)
        <div>
            <flux:heading size="xl" level="1" class="text-2xl! font-black! tracking-tight! sm:text-3xl!">{{ __('Write a note') }}</flux:heading>
            <flux:text class="mt-2 text-lg">{{ __('Only admins and moderators of :name can see it.', ['name' => $ensemble->name]) }}</flux:text>
        </div>

        <div class="rounded-3xl border border-zinc-200/70 bg-white p-5 shadow-sm sm:p-10 dark:border-zinc-800 dark:bg-zinc-800">
            <form wire:submit="save" class="flex flex-col gap-6">
                @include('pages.admin.notes.form-fields')

                <div class="flex flex-col gap-3">
                    <flux:button type="submit" variant="primary" class="w-full" data-test="save-note-button">{{ __('Save the note') }}</flux:button>
                    <flux:button :href="route('admin.notes')" variant="ghost" class="w-full" wire:navigate>{{ __('Not now') }}</flux:button>
                </div>
            </form>
        </div>
    @endif
</div>
