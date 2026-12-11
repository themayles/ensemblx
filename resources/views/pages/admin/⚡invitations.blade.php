<?php

use App\Actions\Invitations\CancelInvitation;
use App\Models\Ensemble;
use App\Models\Invitation;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Invitations')] class extends Component {
    public ?Ensemble $ensemble = null;

    /**
     * Only admins and moderators of the ensemble being looked at get in.
     */
    public function mount(): void
    {
        $ensemble = Auth::user()->currentEnsemble();

        if ($ensemble === null) {
            $this->redirectRoute('dashboard');

            return;
        }

        abort_unless(Gate::allows('viewAdmin', $ensemble), 404);

        $this->ensemble = $ensemble;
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
        <x-pages::admin.layout :ensemble="$ensemble" tab="members" subtab="admin.invitations" :heading="__('Members')">
            <x-slot:action>
                @can('invite', $ensemble)
                    <flux:button :href="route('admin.invite')" variant="primary" icon="envelope" wire:navigate data-test="invite-button">
                        {{ __('Invite a member') }}
                    </flux:button>
                @endcan
            </x-slot:action>

            <div data-test="invitations">
                @if ($this->invitations->isEmpty())
                    <flux:text class="text-base" data-test="no-invitations">{{ __('No invitations yet. Invite someone and you\'ll see how it\'s going here.') }}</flux:text>
                @else
                    <ul class="divide-y divide-zinc-200/70 dark:divide-zinc-700">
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
                                        <flux:button size="sm" variant="ghost" :href="route('admin.invite', ['resend' => $invitation->id])" wire:navigate data-test="resend-invitation">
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
        </x-pages::admin.layout>
    @endif
</section>
