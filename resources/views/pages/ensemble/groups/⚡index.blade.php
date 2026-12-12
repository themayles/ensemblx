<?php

use App\Models\Ensemble;
use App\Models\Group;
use App\Models\Membership;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Groups')] class extends Component {
    public ?Ensemble $ensemble = null;

    /**
     * Show the groups of the ensemble the person is looking at.
     * Someone in no ensemble goes home.
     */
    public function mount(): void
    {
        $this->ensemble = Auth::user()->currentEnsemble();

        if ($this->ensemble === null) {
            $this->redirectRoute('dashboard');
        }
    }

    #[Computed]
    public function membership(): ?Membership
    {
        return $this->ensemble === null ? null : Auth::user()->membershipOf($this->ensemble);
    }

    /**
     * The groups this person may see, A to Z, with how many people are in each
     * and whether this person is one of them.
     *
     * @return Collection<int, Group>
     */
    #[Computed]
    public function groups(): Collection
    {
        if ($this->membership === null) {
            return new Collection;
        }

        $membershipId = $this->membership->id;

        return Group::visibleTo($this->membership)
            ->withCount('memberships')
            ->withExists(['memberships as viewer_is_in' => fn ($query) => $query->whereKey($membershipId)])
            ->get();
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::ensemble.layout :ensemble="$ensemble" tab="groups" :heading="__('Groups')">
            <x-slot:action>
                @can('create', [\App\Models\Group::class, $ensemble])
                    <flux:button :href="route('ensemble.groups.create')" variant="primary" icon="plus" wire:navigate data-test="new-group-button">
                        {{ __('Start a group') }}
                    </flux:button>
                @endcan
            </x-slot:action>

            @if ($this->groups->isEmpty())
                <div class="py-10 text-center" data-test="no-groups">
                    <flux:heading size="lg" level="3" class="font-bold!">{{ __('No groups yet.') }}</flux:heading>
                    <flux:text class="mx-auto mt-2 max-w-md text-base">
                        @can('create', [\App\Models\Group::class, $ensemble])
                            {{ __('Groups gather people together, like a section or the committee. Start one to get going.') }}
                        @else
                            {{ __('Groups gather people together, like a section or the committee. When one is set up, you\'ll see it here.') }}
                        @endcan
                    </flux:text>
                </div>
            @else
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-test="groups-list">
                    @foreach ($this->groups as $group)
                        <a
                            href="{{ route('ensemble.groups.show', $group) }}"
                            wire:navigate
                            class="block rounded-2xl border border-zinc-200/70 p-6 transition hover:border-accent hover:shadow-sm dark:border-zinc-700"
                            data-test="group"
                        >
                            <flux:heading size="lg" level="3" class="font-bold!">{{ $group->name }}</flux:heading>

                            @if ($group->description)
                                <flux:text class="mt-1 line-clamp-2">{{ $group->description }}</flux:text>
                            @endif

                            <div class="mt-4 flex flex-wrap items-center gap-2">
                                <flux:badge size="sm" color="zinc">
                                    {{ trans_choice('{0} Nobody yet|{1} 1 person|[2,*] :count people', $group->memberships_count) }}
                                </flux:badge>

                                @if ($group->viewer_is_in)
                                    <flux:badge size="sm" color="green" icon="check" data-test="you-are-in">{{ __('You\'re in this group') }}</flux:badge>
                                @endif

                                @if ($group->is_all_members)
                                    <flux:badge size="sm" color="orange" icon="sparkles" data-test="automatic-badge">{{ __('Automatic') }}</flux:badge>
                                @endif

                                @unless ($group->is_public)
                                    <flux:badge size="sm" color="amber" icon="lock-closed" data-test="private-badge">{{ __('Private') }}</flux:badge>
                                @endunless
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif
        </x-pages::ensemble.layout>
    @endif
</section>
