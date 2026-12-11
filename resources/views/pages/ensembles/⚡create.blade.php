<?php

use App\Actions\CreateEnsemble;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Start another ensemble')] class extends Component {
    public string $ensemble_name = '';
    public string $ensemble_type = '';
    public string $ensemble_type_other = '';
    public string $town = '';

    /**
     * Start the new ensemble, with the logged in person as its admin.
     */
    public function create(CreateEnsemble $createEnsemble): void
    {
        $validated = $this->validate(CreateEnsemble::rules(), attributes: CreateEnsemble::attributes());

        $ensemble = DB::transaction(fn () => $createEnsemble->handle(Auth::user(), $validated, 'ensembles'));

        session()->flash('ensemble-created', $ensemble->name);

        $this->redirectRoute('dashboard', navigate: true);
    }
}; ?>

<div class="mx-auto max-w-2xl space-y-8">
    <div>
        <flux:heading size="xl" level="1" class="text-2xl! font-extrabold! tracking-tight! sm:text-3xl!">{{ __('Start another ensemble') }}</flux:heading>
        <flux:text class="mt-2 text-lg">{{ __('Just like when you signed up, you\'ll be the one looking after it.') }}</flux:text>
    </div>

    <div class="rounded-3xl border border-zinc-200/70 bg-white p-8 shadow-sm sm:p-10 dark:border-zinc-800 dark:bg-zinc-800">
        <form wire:submit="create" class="flex flex-col gap-6">
            <flux:input
                wire:model="ensemble_name"
                :label="__('Ensemble name')"
                type="text"
                required
                autofocus
                autocomplete="organization"
                :placeholder="__('For example, Ballarat Concert Band')"
            />

            <flux:select wire:model.live="ensemble_type" :label="__('What kind of ensemble is it?')" :placeholder="__('Choose one')" required>
                @foreach (\App\Enums\EnsembleType::cases() as $type)
                    <flux:select.option :value="$type->value">{{ $type->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            @if ($ensemble_type === \App\Enums\EnsembleType::Other->value)
                <flux:input
                    wire:model="ensemble_type_other"
                    :label="__('Tell us what kind')"
                    type="text"
                    required
                    :placeholder="__('For example, Ukulele Group')"
                    data-test="type-other"
                />
            @endif

            <flux:input
                wire:model="town"
                :label="__('Town')"
                type="text"
                required
                :description="__('Where you usually rehearse. ensemblx is just for Victoria for now.')"
                :placeholder="__('For example, Bendigo')"
            />

            <div class="flex flex-col gap-3">
                <flux:button type="submit" variant="primary" class="w-full" data-test="create-ensemble-button">
                    {{ __('Create my ensemble') }}
                </flux:button>

                <flux:button :href="route('dashboard')" variant="ghost" class="w-full" wire:navigate>
                    {{ __('Not now') }}
                </flux:button>
            </div>
        </form>
    </div>
</div>
