<?php

use App\Actions\Invitations\AcceptInvitation;
use App\Concerns\PasswordValidationRules;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::auth')] #[Title('Accept invitation')] class extends Component {
    use PasswordValidationRules;

    #[Locked]
    public string $token = '';

    public string $password = '';
    public string $password_confirmation = '';

    /**
     * Someone who already has an account must log in as that account first.
     */
    public function mount(string $token): void
    {
        $this->token = $token;

        if (! $this->invitation->isExpired() && $this->existingUser && ! Auth::check()) {
            redirect()->setIntendedUrl(route('invitations.accept', $token));

            $this->redirectRoute('login');
        }
    }

    /**
     * The invitation for the link, or 404 if there is none.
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
        return User::where('email', $this->invitation->email)->first();
    }

    /**
     * Join the ensemble with the account already logged in.
     */
    public function join(AcceptInvitation $acceptor): void
    {
        $invitation = $this->invitation;

        abort_if($invitation->isExpired(), 410);
        $user = Auth::user();

        abort_unless($user !== null && $user->is($this->existingUser), 403);

        $acceptor->accept($invitation, $user);

        $this->redirectRoute('dashboard', navigate: true);
    }

    /**
     * Create an account with the chosen password and join the ensemble.
     */
    public function register(AcceptInvitation $acceptor): void
    {
        $invitation = $this->invitation;

        abort_if($invitation->isExpired(), 410);
        abort_if(Auth::check() || $this->existingUser !== null, 403);

        $validated = $this->validate(['password' => $this->passwordRules()]);

        $user = $acceptor->acceptAsNewUser($invitation, $validated['password']);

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
        :description="__('You have been invited as :seclevel.', ['seclevel' => $invitation->seclevel->label()])"
    />

    @if ($invitation->isExpired())
        <flux:text class="text-center" data-test="invitation-expired">
            {{ __('This invitation has expired. Please ask for a new one.') }}
        </flux:text>
    @elseif (auth()->check() && auth()->user()->isNot($existingUser))
        <flux:text class="text-center" data-test="invitation-wrong-account">
            {{ __('This invitation is for :email. Log out, then open the link again to accept it.', ['email' => $invitation->email]) }}
        </flux:text>
    @elseif ($existingUser)
        <flux:button variant="primary" wire:click="join" class="w-full" data-test="join-ensemble-button">
            {{ __('Join :ensemble', ['ensemble' => $invitation->ensemble->name]) }}
        </flux:button>
    @else
        <form wire:submit="register" class="flex flex-col gap-6">
            <flux:input :label="__('Name')" :value="$invitation->name" type="text" disabled />

            <flux:input :label="__('Email address')" :value="$invitation->email" type="email" disabled />

            <flux:input
                wire:model="password"
                :label="__('Password')"
                type="password"
                required
                autofocus
                autocomplete="new-password"
                :placeholder="__('Password')"
                viewable
            />

            <flux:input
                wire:model="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                viewable
            />

            <flux:button type="submit" variant="primary" class="w-full" data-test="accept-invitation-button">
                {{ __('Create account and join') }}
            </flux:button>
        </form>
    @endif
</div>
