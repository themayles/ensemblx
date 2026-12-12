<?php

use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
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

    /**
     * Only admins and moderators see when a guest's access ends.
     */
    #[Computed]
    public function canSeeGuestDates(): bool
    {
        return $this->ensemble !== null && Gate::allows('invite', $this->ensemble);
    }

    /**
     * The person to contact about the ensemble: the one picked, or the longest standing admin.
     */
    #[Computed]
    public function contactId(): ?int
    {
        return $this->ensemble?->contactPerson()?->id;
    }

    /**
     * The Musical Director, when they are a member here.
     */
    #[Computed]
    public function directorId(): ?int
    {
        return $this->ensemble?->musicalDirector()?->id;
    }

    /**
     * The Musical Director's name, when they aren't on ensemblx.
     */
    #[Computed]
    public function outsideDirector(): ?string
    {
        return $this->directorId === null ? $this->ensemble?->musicalDirectorName() : null;
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::ensemble.layout :ensemble="$ensemble" tab="members" :heading="__('Members')">
            @if ($this->outsideDirector)
                <p class="mb-4 flex flex-wrap items-center gap-2 text-sm text-zinc-700 dark:text-zinc-200" data-test="outside-director">
                    <flux:badge size="sm" color="violet">{{ __('Musical Director') }}</flux:badge>
                    <span>{{ $this->outsideDirector }}</span>
                    <span class="text-xs text-zinc-400 dark:text-zinc-500">{{ __('(not on ensemblx)') }}</span>
                </p>
            @endif

            <ul class="grid lg:grid-cols-2 lg:gap-x-10" data-test="members-list">
                @foreach ($this->members as $member)
                    @php($ended = $member->membership->hasEnded($ensemble->timezone))
                    <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-zinc-200/70 py-3 dark:border-zinc-700" data-test="member">
                        <span class="flex min-w-0 items-center gap-3">
                            <x-member-photo :name="$member->name" :url="$member->membership->photoUrl()" :class="$ended ? 'opacity-50' : ''" />
                            <a href="{{ route('ensemble.members.show', $member->membership->id) }}" wire:navigate @class(['truncate text-sm hover:underline underline-offset-4', 'text-zinc-700 dark:text-zinc-200' => ! $ended, 'text-zinc-400 dark:text-zinc-500' => $ended]) data-test="member-link">{{ $member->name }}</a>
                        </span>
                        <span class="flex flex-wrap items-center gap-2" data-test="member-badges">
                            @if ($ended)
                                <flux:text class="text-xs" data-test="guest-ended">{{ __('Access ended') }}</flux:text>
                            @elseif ($member->membership->role === \App\Enums\Role::Guest && $member->membership->access_until && $this->canSeeGuestDates)
                                <span class="text-xs text-zinc-400 dark:text-zinc-500" data-test="guest-until">{{ __('Guest until :date', ['date' => \App\Support\Display::date($member->membership->access_until)]) }}</span>
                            @endif
                            @if ($member->membership->primary_instrument)
                                <span class="inline-flex items-center rounded-md border border-zinc-300 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-zinc-600 dark:border-zinc-600 dark:text-zinc-300" data-test="instrument-badge">{{ $member->membership->instrumentName($member->membership->primary_instrument) }}</span>
                            @endif
                            @if ($this->directorId === $member->id)
                                <flux:badge size="sm" color="violet" data-test="director-badge">{{ __('Musical Director') }}</flux:badge>
                            @endif
                            @if ($this->contactId === $member->id)
                                <flux:badge size="sm" color="orange" data-test="contact-badge">{{ __(':Ensemble contact', ['ensemble' => $ensemble->word()]) }}</flux:badge>
                            @endif
                            <flux:badge size="sm" color="zinc">{{ $member->membership->role->label() }}</flux:badge>
                        </span>
                    </li>
                @endforeach
            </ul>
        </x-pages::ensemble.layout>
    @endif
</section>
