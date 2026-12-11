<?php

use App\Actions\Profiles\UpdateProfile;
use App\Models\Ensemble;
use App\Models\Membership;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Edit my profile')] class extends Component {
    public ?Ensemble $ensemble = null;

    public ?Membership $membership = null;

    public string $phone = '';
    public string $town = '';
    public string $fun_fact = '';
    public bool $everywhere = false;

    /**
     * Your profile in the ensemble you are looking at right now.
     */
    public function mount(): void
    {
        $user = Auth::user();
        $ensemble = $user->currentEnsemble();

        if ($ensemble === null) {
            $this->redirectRoute('dashboard');

            return;
        }

        $this->ensemble = $ensemble;
        $this->membership = $user->membershipOf($ensemble);
        $this->phone = $this->membership->phone ?? '';
        $this->town = $this->membership->town ?? '';
        $this->fun_fact = $this->membership->fun_fact ?? '';
    }

    public function save(UpdateProfile $updater): void
    {
        $validated = $this->validate([
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\s.\-]+$/', function (string $attribute, mixed $value, \Closure $fail) {
                if (preg_match_all('/[0-9]/', (string) $value) < 6) {
                    $fail(__('That doesn\'t look like a phone number.'));
                }
            }],
            'town' => ['nullable', 'string', 'max:100'],
            'fun_fact' => ['nullable', 'string', 'max:280'],
            'everywhere' => ['boolean'],
        ], [
            'phone.regex' => __('That doesn\'t look like a phone number.'),
        ], [
            'fun_fact' => __('fun fact'),
        ]);

        $everywhere = $this->everywhere && $this->hasOtherEnsembles;

        $updater->update(Auth::user(), $this->membership, [
            'phone' => $validated['phone'],
            'town' => $validated['town'],
            'fun_fact' => $validated['fun_fact'],
        ], $everywhere);

        Flux::toast(variant: 'success', text: $everywhere ? __('Saved to all your profiles.') : __('Saved.'));

        $this->redirectRoute('ensemble.members.show', $this->membership, navigate: true);
    }

    /**
     * The copy to all box only makes sense for someone in more than one ensemble.
     */
    #[Computed]
    public function hasOtherEnsembles(): bool
    {
        return Membership::where('user_id', Auth::id())->count() > 1;
    }
}; ?>

<section class="w-full">
    @if ($ensemble && $membership)
        <x-pages::ensemble.layout
            :ensemble="$ensemble"
            tab="members"
            :heading="__('Edit my profile')"
            :subheading="__('Everyone in :name can see this.', ['name' => $ensemble->name])"
        >
            <form wire:submit="save" class="flex flex-col gap-6" data-test="profile-form">
                <flux:input wire:model="phone" :label="__('Phone')" :description="__('Optional. Leave it empty if you would rather not share it.')" type="tel" maxlength="30" />

                <flux:input wire:model="town" :label="__('Town')" :description="__('Optional.')" type="text" maxlength="100" />

                <flux:textarea
                    wire:model="fun_fact"
                    :label="__('Fun fact')"
                    :description="__('Optional. Something the others might not know about you. Up to 280 characters.')"
                    rows="2"
                    maxlength="280"
                />

                @if ($this->hasOtherEnsembles)
                    <flux:checkbox
                        wire:model="everywhere"
                        :label="__('For all ensemblx memberships')"
                        :description="__('Copies these details to your profile everywhere you belong. You can still change each one later.')"
                        data-test="everywhere-checkbox"
                    />
                @endif

                <div class="flex flex-col gap-3 sm:flex-row-reverse sm:items-center">
                    <flux:button type="submit" variant="primary" class="w-full sm:w-auto" data-test="save-profile-button">
                        {{ __('Save') }}
                    </flux:button>
                    <flux:button variant="ghost" :href="route('ensemble.members.show', $membership)" wire:navigate>
                        {{ __('Cancel') }}
                    </flux:button>
                </div>
            </form>
        </x-pages::ensemble.layout>
    @endif
</section>
