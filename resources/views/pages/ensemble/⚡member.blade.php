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

    /**
     * Gentle prompts for the owner about what is still missing. Phone is never pushed.
     *
     * @return list<string>
     */
    #[Computed]
    public function nudges(): array
    {
        $m = $this->membership;

        return array_values(array_filter([
            $m->photo_path === null ? __('Add a photo so people can put a face to the name.') : null,
            $m->instruments->isEmpty() ? __('Add the instruments you play.') : null,
            blank($m->town) ? __('Add your town so people know where you\'re from.') : null,
            blank($m->fun_fact) ? __('Add a fun fact so people get to know you.') : null,
        ]));
    }

    /**
     * Nothing filled in but the name.
     */
    #[Computed]
    public function isBare(): bool
    {
        $m = $this->membership;

        return $m->photo_path === null && $m->instruments->isEmpty() && blank($m->town) && blank($m->fun_fact) && blank($m->phone);
    }

    #[Computed]
    public function hasOtherEnsembles(): bool
    {
        return Membership::where('user_id', $this->membership->user_id)->count() > 1;
    }

    #[Computed]
    public function isContact(): bool
    {
        return $this->ensemble->contactPerson()?->id === $this->membership->user_id;
    }

    #[Computed]
    public function isDirector(): bool
    {
        return $this->ensemble->musicalDirector()?->id === $this->membership->user_id;
    }
}; ?>

<section class="w-full">
    @if ($ensemble && $membership)
        <x-pages::ensemble.layout
            :ensemble="$ensemble"
            tab="members"
            :heading="$this->isMine ? __('Your :ensemble profile', ['ensemble' => $ensemble->word()]) : $membership->user->name"
        >
            <x-slot:action>
                @if ($this->isMine)
                    <flux:button :href="route('member-profile.edit')" variant="primary" icon="pencil-square" wire:navigate data-test="edit-profile-button">
                        {{ __('Edit my profile') }}
                    </flux:button>
                @endif
            </x-slot:action>

            @if ($this->isMine)
                <flux:text class="-mt-3 mb-6 text-sm" data-test="profile-note">
                    {{ __('This is how other members of :name see you.', ['name' => $ensemble->name]) }}
                    @if ($this->hasOtherEnsembles)
                        {{ __('Your profile in any other :ensemble can be different.', ['ensemble' => $ensemble->word()]) }}
                    @endif
                </flux:text>
            @endif

            <div class="flex flex-col items-center gap-8 sm:flex-row sm:items-start" data-test="profile-card">
                <div class="shrink-0">
                    @if ($membership->photo_path)
                        <img src="{{ $membership->photoUrl() }}" alt="{{ $membership->user->name }}" class="size-32 rounded-full object-cover shadow-sm sm:size-40" data-test="profile-photo" />
                    @else
                        <div class="flex size-32 items-center justify-center rounded-full bg-accent/15 text-4xl font-black text-accent-content sm:size-40" data-test="profile-initials">
                            {{ $membership->user->initials() }}
                        </div>
                    @endif
                </div>

                <div class="min-w-0 flex-1">
                    <div class="mb-5 flex flex-wrap items-center justify-center gap-2 sm:justify-start">
                        @if ($membership->primary_instrument)
                            <span class="inline-flex items-center rounded-md border border-zinc-300 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-zinc-600 dark:border-zinc-600 dark:text-zinc-300" data-test="instrument-badge">{{ $membership->instrumentName($membership->primary_instrument) }}</span>
                        @endif
                        @if ($this->isDirector)
                            <flux:badge size="sm" color="violet" data-test="director-badge">{{ __('Musical Director') }}</flux:badge>
                        @endif
                        @if ($this->isContact)
                            <flux:badge size="sm" color="orange" data-test="contact-badge">{{ __(':Ensemble contact', ['ensemble' => $ensemble->word()]) }}</flux:badge>
                        @endif
                        <flux:badge size="sm" color="zinc" data-test="role-badge">{{ $membership->role->label() }}</flux:badge>
                    </div>

                    <div class="space-y-4 text-lg leading-relaxed text-zinc-700 dark:text-zinc-200" data-test="profile-story">
                        @foreach (\App\Support\ProfileStory::for($membership, $ensemble->word()) as $sentence)
                            <p @class(['text-2xl font-bold text-zinc-900 dark:text-white' => $loop->first])>{{ $sentence }}</p>
                        @endforeach
                    </div>

                    @if ($this->isMine && $this->nudges !== [])
                        <div class="mt-8 rounded-2xl bg-accent/10 px-5 py-4" data-test="profile-nudges">
                            <ul class="space-y-2 text-sm text-zinc-700 dark:text-zinc-200">
                                @foreach ($this->nudges as $nudge)
                                    <li class="flex items-start gap-2">
                                        <flux:icon name="sparkles" variant="mini" class="mt-0.5 size-4 shrink-0 text-accent-content" />
                                        <a href="{{ route('member-profile.edit') }}" wire:navigate class="hover:underline underline-offset-4">{{ $nudge }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @elseif (! $this->isMine && $this->isBare)
                        <flux:text class="mt-6 text-base" data-test="empty-profile">{{ __(':name hasn\'t added much yet. Say hello next time you see them!', ['name' => $membership->user->first_name]) }}</flux:text>
                    @endif
                </div>
            </div>
        </x-pages::ensemble.layout>

        <p class="mt-6 text-center text-sm">
            <a href="{{ route('ensemble.members') }}" wire:navigate class="text-zinc-500 underline-offset-4 hover:text-zinc-800 hover:underline dark:text-zinc-400 dark:hover:text-white" data-test="back-to-members">{{ __('Back to the members list.') }}</a>
        </p>
    @endif
</section>
