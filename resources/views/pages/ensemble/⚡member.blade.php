<?php

use App\Models\Ensemble;
use App\Models\Membership;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profile')] class extends Component {
    public ?Ensemble $ensemble = null;

    public ?Membership $membership = null;

    /**
     * Anyone in the ensemble can look at the profile of anyone else in it.
     */
    public function mount(Membership $membership): void
    {
        $ensemble = Auth::user()->currentEnsemble();

        if ($ensemble === null) {
            $this->redirectRoute('dashboard');

            return;
        }

        abort_unless((int) $membership->ensemble_id === (int) $ensemble->id, 404);

        $this->ensemble = $ensemble;
        $this->membership = $membership->load('user', 'instruments');
    }

    #[Computed]
    public function isMine(): bool
    {
        return (int) $this->membership->user_id === (int) Auth::id();
    }

    #[Computed]
    public function isContact(): bool
    {
        return $this->ensemble->contactPerson()?->id === $this->membership->user_id;
    }
}; ?>

<section class="w-full">
    @if ($ensemble && $membership)
        <x-pages::ensemble.layout
            :ensemble="$ensemble"
            tab="members"
            :heading="$this->isMine ? __('Your :ensemble profile', ['ensemble' => $ensemble->word()]) : $membership->user->name"
            :subheading="$this->isMine ? __('This is only for :name. Your profile in any other :ensemble can be different.', ['name' => $ensemble->name, 'ensemble' => $ensemble->word()]) : null"
        >
            <x-slot:action>
                @if ($this->isMine)
                    <flux:button :href="route('member-profile.edit')" variant="primary" icon="pencil-square" wire:navigate data-test="edit-profile-button">
                        {{ __('Edit my profile') }}
                    </flux:button>
                @endif
            </x-slot:action>

            <div class="mb-6 flex flex-wrap items-center gap-2">
                @if ($this->isContact)
                    <flux:badge size="sm" color="orange" data-test="contact-badge">{{ __(':Ensemble contact', ['ensemble' => $ensemble->word()]) }}</flux:badge>
                @endif
                <flux:badge size="sm" color="zinc" data-test="role-badge">{{ $membership->role->label() }}</flux:badge>
            </div>

            @php
                $instrumentNames = array_map(fn ($i) => $membership->instrumentName($i), $membership->instrumentList());
                $rows = array_filter([
                    'instruments' => implode(', ', $instrumentNames),
                    'phone' => $membership->phone,
                    'town' => $membership->town,
                    'fun_fact' => $membership->fun_fact,
                ], fn ($value) => filled($value));
                $labels = ['instruments' => __('Plays'), 'phone' => __('Phone'), 'town' => __('Town'), 'fun_fact' => __('Fun fact')];
            @endphp

            @if ($rows === [])
                <flux:text class="text-base" data-test="empty-profile">
                    @if ($this->isMine)
                        {{ __('Your profile is empty. Add a few details so everyone gets to know you.') }}
                    @else
                        {{ __(':name hasn\'t filled in their profile yet.', ['name' => $membership->user->first_name]) }}
                    @endif
                </flux:text>
            @else
                <dl class="divide-y divide-zinc-200/70 dark:divide-zinc-700" data-test="profile-list">
                    @foreach ($rows as $field => $value)
                        <div class="grid gap-1 py-3 sm:grid-cols-3 sm:gap-4" data-test="profile-{{ $field }}">
                            <dt class="text-sm font-medium text-zinc-500 dark:text-white/70">{{ $labels[$field] }}</dt>
                            <dd class="text-sm whitespace-pre-line text-zinc-800 sm:col-span-2 dark:text-zinc-100">
                                @if ($field === 'phone')
                                    <a href="tel:{{ preg_replace('/[^0-9+]/', '', $value) }}" class="underline decoration-zinc-300 underline-offset-4 hover:decoration-current">{{ $value }}</a>
                                @else
                                    {{ $value }}
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </x-pages::ensemble.layout>
    @endif
</section>
