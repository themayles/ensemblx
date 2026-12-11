<?php

use App\Actions\Invitations\AcceptInvitation;
use App\Concerns\PasswordValidationRules;
use App\Enums\InvitationStatus;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::auth')] #[Title('Join your ensemble')] class extends Component {
    use PasswordValidationRules;

    #[Locked]
    public string $token = '';

    public string $first_name = '';
    public string $last_name = '';
    public string $password = '';
    public string $password_confirmation = '';

    /**
     * Someone who already has an account logs in as that account first,
     * then comes straight back here.
     */
    public function mount(string $token): void
    {
        $this->token = $token;
        $this->first_name = $this->invitation->first_name;
        $this->last_name = $this->invitation->last_name;

        if ($this->invitation->isOpen() && $this->existingUser !== null && ! Auth::check()) {
            redirect()->setIntendedUrl(route('invitations.accept', $token));

            $this->redirectRoute('login');
        }
    }

    /**
     * The invitation for this link. A wrong link is "not found".
     */
    #[Computed]
    public function invitation(): Invitation
    {
        return Invitation::findByToken($this->token) ?? abort(404);
    }

    /**
     * The account that already uses the invited email address, if any.
     */
    #[Computed]
    public function existingUser(): ?User
    {
        return $this->invitation->existingUser();
    }

    /**
     * Join the ensemble with the account that is logged in.
     */
    public function join(AcceptInvitation $acceptor): void
    {
        $invitation = $this->invitation;

        abort_unless($invitation->isOpen(), 410);

        $user = Auth::user();

        abort_unless($user !== null && $user->is($this->existingUser), 403);

        $acceptor->accept($invitation, $user);

        $this->redirectRoute('dashboard', navigate: true);
    }

    /**
     * Make an account with the chosen password and join the ensemble.
     */
    public function register(AcceptInvitation $acceptor): void
    {
        $invitation = $this->invitation;

        abort_unless($invitation->isOpen(), 410);
        abort_if(Auth::check() || $this->existingUser !== null, 403);

        $validated = $this->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'password' => $this->passwordRules(),
        ], attributes: [
            'first_name' => __('first name'),
            'last_name' => __('last name'),
        ]);

        $user = $acceptor->acceptAsNewUser($invitation, $validated['first_name'], $validated['last_name'], $validated['password']);

        Auth::login($user);

        session()->regenerate();

        $this->redirectRoute('dashboard', navigate: true);
    }
}; ?>

@php
    $invitation = $this->invitation;
    $existingUser = $this->existingUser;
@endphp

<div class="flex flex-col gap-6">
    <x-auth-header
        :title="__('Join :ensemble', ['ensemble' => $invitation->ensemble->name])"
        :description="$invitation->inviter
            ? __(':inviter has invited you to join as :role.', ['inviter' => $invitation->inviter->name, 'role' => mb_strtolower($invitation->role->label())])
            : __('You have been invited to join as :role.', ['role' => mb_strtolower($invitation->role->label())])"
    />

    @if ($invitation->currentStatus() === InvitationStatus::Accepted)
        <flux:text class="text-center" data-test="invitation-accepted">
            {{ __('This invitation has already been used.') }}
        </flux:text>
        <flux:button :href="route('dashboard')" variant="primary" class="w-full">{{ __('Go to ensemblx') }}</flux:button>
    @elseif ($invitation->currentStatus() === InvitationStatus::Cancelled)
        <flux:text class="text-center" data-test="invitation-cancelled">
            {{ __('This invitation was cancelled. Ask whoever invited you if you think that\'s a mistake.') }}
        </flux:text>
    @elseif ($invitation->currentStatus() === InvitationStatus::Declined)
        <flux:text class="text-center" data-test="invitation-declined">
            {{ __('You said no to this invitation. Ask whoever invited you to send it again if you change your mind.') }}
        </flux:text>
    @elseif ($invitation->currentStatus() === InvitationStatus::TimedOut)
        <flux:text class="text-center" data-test="invitation-expired">
            {{ __('This link has run out. Ask whoever invited you to send a new one.') }}
        </flux:text>
    @elseif (auth()->check() && auth()->user()->isNot($existingUser))
        <flux:text class="text-center" data-test="invitation-wrong-account">
            {{ __('This invitation is for :email. Log out, then open the link again to join.', ['email' => $invitation->email]) }}
        </flux:text>
    @elseif ($existingUser)
        <flux:button variant="primary" wire:click="join" class="w-full" data-test="join-button">
            {{ __('Join :ensemble', ['ensemble' => $invitation->ensemble->name]) }}
        </flux:button>
    @else
        <form wire:submit="register" class="flex flex-col gap-6">
            <flux:text>{{ __('Choose a password and you\'re in.') }}</flux:text>

            <div class="grid gap-6 sm:grid-cols-2">
                <flux:input wire:model="first_name" :label="__('First name')" type="text" required autocomplete="given-name" />
                <flux:input wire:model="last_name" :label="__('Last name')" type="text" required autocomplete="family-name" />
            </div>

            <flux:input :label="__('Email address')" :value="$invitation->email" type="email" disabled />

            <flux:input
                wire:model="password"
                :label="__('Password')"
                type="password"
                required
                autofocus
                autocomplete="new-password"
                viewable
            />

            <flux:input
                wire:model="password_confirmation"
                :label="__('Type it again')"
                type="password"
                required
                autocomplete="new-password"
                viewable
            />

            <flux:button type="submit" variant="primary" class="w-full" data-test="register-button">
                {{ __('Join :ensemble', ['ensemble' => $invitation->ensemble->name]) }}
            </flux:button>
        </form>
    @endif
</div>
