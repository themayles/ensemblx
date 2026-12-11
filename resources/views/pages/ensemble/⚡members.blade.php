<?php

use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Members')] class extends Component {
    public ?Ensemble $ensemble = null;

    /**
     * Show the ensemble the person is looking at. Someone in no ensemble goes home.
     */
    public function mount(): void
    {
        $ensemble = Auth::user()->currentEnsemble();

        if ($ensemble === null) {
            $this->redirectRoute('dashboard');

            return;
        }

        $this->ensemble = $ensemble;
    }

    /**
     * Everyone in the ensemble, A to Z by first name.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function members(): Collection
    {
        if ($this->ensemble === null) {
            return new Collection;
        }

        return $this->ensemble->users()
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::ensemble.layout :ensemble="$ensemble" tab="members" :heading="__('Members')">
            <x-slot:action>
                @can('invite', $ensemble)
                    <flux:button :href="route('ensemble.members.invite')" variant="primary" icon="envelope" wire:navigate data-test="invite-button">
                        {{ __('Invite a member') }}
                    </flux:button>
                @endcan
            </x-slot:action>

            <ul class="divide-y divide-zinc-200/70 dark:divide-zinc-700" data-test="members-list">
                @foreach ($this->members as $member)
                    <li class="flex items-center justify-between gap-4 py-3" data-test="member">
                        <span class="truncate text-sm text-zinc-700 dark:text-zinc-200">{{ $member->name }}</span>
                        <flux:badge size="sm" color="zinc">{{ $member->membership->role->label() }}</flux:badge>
                    </li>
                @endforeach
            </ul>
        </x-pages::ensemble.layout>
    @endif
</section>
