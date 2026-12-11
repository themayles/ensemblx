<?php

use App\Actions\Invitations\CancelInvitation;
use App\Models\Ensemble;
use App\Models\Invitation;
use App\Models\User;
use Flux\Flux;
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
     * Every invitation sent for this ensemble, most recently sent first.
     * Only admins and moderators see them.
     *
     * @return Collection<int, Invitation>
     */
    #[Computed]
    public function invitations(): Collection
    {
        if ($this->ensemble === null || ! Gate::allows('invite', $this->ensemble)) {
            return new Collection;
        }

        return $this->ensemble->invitations()
            ->latest('expires_at')
            ->latest('id')
            ->get();
    }

    public function cancelInvitation(int $id, CancelInvitation $canceller): void
    {
        $invitation = $this->ensemble?->invitations()->find($id);

        abort_if($invitation === null, 404);

        Gate::authorize('cancel', $invitation);

        $canceller->cancel($invitation, Auth::user());

        unset($this->invitations);

        Flux::toast(text: __('Invitation for :name cancelled.', ['name' => $invitation->name]));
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
                    @php($ended = $member->membership->hasEnded($ensemble->timezone))
                    <li class="flex items-center justify-between gap-4 py-3" data-test="member">
                        <span class="flex min-w-0 items-center gap-3">
                            <x-member-photo :name="$member->name" :url="$member->membership->photoUrl()" :class="$ended ? 'opacity-50' : ''" />
                            <a href="{{ route('ensemble.members.show', $member->membership->id) }}" wire:navigate @class(['truncate text-sm hover:underline underline-offset-4', 'text-zinc-700 dark:text-zinc-200' => ! $ended, 'text-zinc-400 dark:text-zinc-500' => $ended]) data-test="member-link">{{ $member->name }}</a>
                        </span>
                        <span class="flex shrink-0 items-center gap-2">
                            @if ($ended)
                                <flux:text class="text-xs" data-test="guest-ended">{{ __('Access ended') }}</flux:text>
                            @elseif ($member->membership->role === \App\Enums\Role::Guest && $member->membership->access_until && $this->canSeeGuestDates)
                                <span class="text-xs text-zinc-400 dark:text-zinc-500" data-test="guest-until">{{ __('Guest until :date', ['date' => \App\Support\Display::date($member->membership->access_until)]) }}</span>
                            @endif
                            @if ($member->membership->primary_instrument)
                                <span class="inline-flex items-center rounded-md border border-zinc-300 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-zinc-600 dark:border-zinc-600 dark:text-zinc-300" data-test="instrument-badge">{{ $member->membership->instrumentName($member->membership->primary_instrument) }}</span>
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

        @can('invite', $ensemble)
            <div class="mt-8 rounded-3xl border border-zinc-200/70 bg-white p-8 shadow-sm sm:p-10 dark:border-zinc-800 dark:bg-zinc-800" data-test="invitations">
                <flux:heading size="xl" level="2" class="text-xl! font-extrabold! tracking-tight!">{{ __('Invitations') }}</flux:heading>

                @if ($this->invitations->isEmpty())
                    <flux:text class="mt-2 text-base" data-test="no-invitations">{{ __('No invitations yet. Invite someone and you\'ll see how it\'s going here.') }}</flux:text>
                @else
                    <ul class="mt-3 divide-y divide-zinc-200/70 dark:divide-zinc-700">
                        @foreach ($this->invitations as $invitation)
                            @php($status = $invitation->currentStatus())
                            <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-3" wire:key="invitation-{{ $invitation->id }}" data-test="invitation">
                                <div class="min-w-0">
                                    <div class="truncate text-sm text-zinc-700 dark:text-zinc-200">{{ $invitation->name }}</div>
                                    <div class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ $invitation->email }} · {{ $invitation->role->label() }}{{ $invitation->role === \App\Enums\Role::Guest && $invitation->access_until ? ' '.__('until :date', ['date' => \App\Support\Display::date($invitation->access_until)]) : '' }} · {{ __('Sent :date', ['date' => \App\Support\Display::date($invitation->sentAt()->timezone($ensemble->timezone))]) }}
                                    </div>
                                </div>

                                <div class="flex items-center gap-2">
                                    <flux:badge
                                        size="sm"
                                        :color="match ($status) {
                                            \App\Enums\InvitationStatus::Accepted => 'green',
                                            \App\Enums\InvitationStatus::Pending => 'amber',
                                            default => 'zinc',
                                        }"
                                        data-test="invitation-status"
                                    >{{ $status->label() }}</flux:badge>

                                    @can('resend', $invitation)
                                        <flux:button size="sm" variant="ghost" :href="route('ensemble.members.invite', ['resend' => $invitation->id])" wire:navigate data-test="resend-invitation">
                                            {{ __('Resend') }}
                                        </flux:button>
                                    @endcan

                                    @can('cancel', $invitation)
                                        <flux:button
                                            size="sm"
                                            variant="ghost"
                                            wire:click="cancelInvitation({{ $invitation->id }})"
                                            wire:confirm="{{ __('Cancel the invitation for :name? Their link will stop working.', ['name' => $invitation->name]) }}"
                                            data-test="cancel-invitation"
                                        >
                                            {{ __('Cancel') }}
                                        </flux:button>
                                    @endcan
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endcan
    @endif
</section>
