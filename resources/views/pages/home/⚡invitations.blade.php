<?php

use App\Actions\Invitations\AcceptInvitation;
use App\Enums\InvitationStatus;
use App\Models\Invitation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    /**
     * Invitations sent to this person's email address that they can still use,
     * for ensembles they are not in yet. The same ones the emailed link would let them join.
     *
     * @return Collection<int, Invitation>
     */
    #[Computed]
    public function invitations(): Collection
    {
        $user = Auth::user();

        return Invitation::query()
            ->whereRaw('lower(email) = ?', [mb_strtolower($user->email)])
            ->where('status', InvitationStatus::Pending)
            ->where('expires_at', '>', now())
            ->whereDoesntHave('ensemble.users', fn ($query) => $query->whereKey($user->id))
            ->with(['ensemble', 'inviter'])
            ->oldest()
            ->get();
    }

    /**
     * Join the ensemble, just like pressing Join from the email.
     * Not called "join": in the browser that name runs JavaScript's own array join instead.
     */
    public function joinEnsemble(int $invitationId, AcceptInvitation $acceptor): void
    {
        $invitation = $this->invitations->firstWhere('id', $invitationId);

        abort_if($invitation === null, 404);

        $acceptor->accept($invitation, Auth::user());

        $this->redirectRoute('dashboard', navigate: true);
    }
}; ?>

<div>
    @if ($this->invitations->isNotEmpty())
        <div class="space-y-4" data-test="home-invitations">
            @foreach ($this->invitations as $invitation)
                <section
                    wire:key="invitation-{{ $invitation->id }}"
                    class="flex flex-col gap-4 rounded-2xl border border-orange-200 bg-orange-50 px-6 py-5 shadow-sm sm:flex-row sm:items-center sm:justify-between dark:border-orange-900 dark:bg-orange-950/40"
                    data-test="home-invitation"
                >
                    <div class="min-w-0">
                        <p class="text-lg font-bold text-zinc-900 dark:text-white">
                            {{ __('You\'ve been invited to join :ensemble', ['ensemble' => $invitation->ensemble->name]) }}
                            <span aria-hidden="true">🎉</span>
                        </p>
                        <p class="text-sm text-zinc-600 dark:text-zinc-300">
                            {{ $invitation->inviter
                                ? __(':inviter has invited you to join as :role.', ['inviter' => $invitation->inviter->name, 'role' => $invitation->role->withArticle()])
                                : __('You have been invited to join as :role.', ['role' => $invitation->role->withArticle()]) }}
                        </p>
                    </div>
                    <flux:button variant="primary" wire:click="joinEnsemble({{ $invitation->id }})" class="shrink-0" data-test="home-invitation-join">
                        {{ __('Join') }}
                    </flux:button>
                </section>
            @endforeach
        </div>
    @endif
</div>
