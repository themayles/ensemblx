<?php

use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Home page settings')] class extends Component {
    public string $upcoming_days = '14';

    public function mount(): void
    {
        $this->upcoming_days = (string) Auth::user()->upcoming_days;
    }

    public function save(): void
    {
        $validated = $this->validate([
            'upcoming_days' => ['required', 'integer', 'min:1', 'max:90'],
        ], [
            'upcoming_days.*' => __('Pick a number of days from 1 to 90.'),
        ]);

        $user = Auth::user();
        $old = $user->upcoming_days;
        $new = (int) $validated['upcoming_days'];

        if ($old !== $new) {
            $user->forceFill(['upcoming_days' => $new])->save();

            activity('settings')
                ->performedOn($user)
                ->causedBy($user)
                ->event('updated')
                ->withProperties(['old' => ['upcoming_days' => $old], 'attributes' => ['upcoming_days' => $new]])
                ->log('Changed how many days of events the home page shows');
        }

        $this->upcoming_days = (string) $new;

        Flux::toast(variant: 'success', text: __('Saved.'));
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Home page settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Home page')" :subheading="__('Choose how far ahead your home page looks for events, across all your ensembles.')">
        <form wire:submit="save" class="flex flex-col gap-6">
            <flux:input
                wire:model="upcoming_days"
                :label="__('How many days ahead?')"
                :description="__('Your home page shows your events for this many days. Pick from 1 to 90. It starts at 14.')"
                type="number"
                min="1"
                max="90"
                required
                class="max-w-40"
                data-test="upcoming-days"
            />

            <div>
                <flux:button variant="primary" type="submit" data-test="save-home-settings">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </x-pages::settings.layout>
</section>
