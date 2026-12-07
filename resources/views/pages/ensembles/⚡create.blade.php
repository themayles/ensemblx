<?php

use App\Actions\Ensembles\CreateEnsemble;
use App\Models\Ensemble;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Create ensemble')] class extends Component {
    public string $name = '';

    /**
     * Create the ensemble with the current user as its Admin.
     */
    public function create(CreateEnsemble $creator): void
    {
        $this->authorize('create', Ensemble::class);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
        ], attributes: ['name' => __('ensemble name')]);

        DB::transaction(fn (): Ensemble => $creator->create(Auth::user(), $validated['name']));

        Flux::toast(variant: 'success', text: __(':name has been created.', ['name' => $validated['name']]));

        $this->redirectRoute('dashboard', navigate: true);
    }
}; ?>

<section class="w-full max-w-lg">
    <flux:heading size="xl" level="1">{{ __('Create ensemble') }}</flux:heading>
    <flux:subheading class="mb-6">{{ __('You will be the Admin of the new ensemble. Invite others from its Admin section.') }}</flux:subheading>

    <form wire:submit="create" class="space-y-6">
        <flux:input wire:model="name" :label="__('Ensemble name')" type="text" required autofocus autocomplete="organization" />

        <div class="flex items-center gap-4">
            <flux:button variant="primary" type="submit" data-test="create-ensemble-button">
                {{ __('Create ensemble') }}
            </flux:button>

            <flux:link :href="route('dashboard')" wire:navigate>{{ __('Cancel') }}</flux:link>
        </div>
    </form>
</section>
