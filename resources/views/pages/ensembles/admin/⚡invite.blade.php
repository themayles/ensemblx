<?php

use App\Actions\Invitations\SendInvitation;
use App\Enums\Role;
use App\Models\Ensemble;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Invite member')] class extends Component {
    public Ensemble $ensemble;

    public string $name = '';
    public string $email = '';
    public string $role = '';
    public string $accessUntil = '';

    /**
     * Whether the chosen role is Guest, the only role with an
     * access until date.
     */
    #[Computed]
    public function invitingGuest(): bool
    {
        return $this->role === Role::Guest->value;
    }

    /**
     * The roles the current user may give.
     *
     * @return array<int, Role>
     */
    #[Computed]
    public function roles(): array
    {
        return array_values(array_filter(
            Role::cases(),
            fn (Role $role): bool => Gate::allows('assignRole', [$this->ensemble, $role]),
        ));
    }

    /**
     * Email an invitation to join the ensemble.
     */
    public function invite(SendInvitation $sender): void
    {
        $this->authorize('administer', $this->ensemble);

        if (config('fortify.lowercase_usernames')) {
            $this->email = Str::lower($this->email);
        }

        if (! $this->invitingGuest) {
            $this->accessUntil = '';
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'email', 'max:255',
                function (string $attribute, string $value, \Closure $fail): void {
                    if ($this->ensemble->hasMemberWithEmail($value)) {
                        $fail(__('That person is already a member of this ensemble.'));
                    }
                },
            ],
            'role' => ['required', Rule::in(array_map(fn (Role $s): string => $s->value, $this->roles))],
            'accessUntil' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], attributes: ['role' => __('role'), 'accessUntil' => __('access until')]);

        $role = Role::from($validated['role']);

        $this->authorize('assignRole', [$this->ensemble, $role]);

        $accessUntil = $this->accessUntil === '' ? null : Carbon::parse($this->accessUntil);

        $sender->send($this->ensemble, Auth::user(), $validated['name'], $validated['email'], $role, $accessUntil);

        Flux::toast(variant: 'success', text: __('Invitation sent to :email.', ['email' => $validated['email']]));

        $this->redirectRoute('ensembles.admin.members', $this->ensemble, navigate: true);
    }
}; ?>

<section class="w-full max-w-lg">
    <flux:heading size="xl" level="1">{{ $ensemble->name }}</flux:heading>
    <flux:subheading class="mb-6">{{ __('Admin') }} · {{ __('Members') }} · {{ __('Invite') }}</flux:subheading>

    <form wire:submit="invite" class="space-y-6">
        <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus />

        <flux:input wire:model="email" :label="__('Email')" type="email" required />

        <flux:select wire:model.live="role" :label="__('Role')" :placeholder="__('Choose a role')" required>
            @foreach ($this->roles as $option)
                <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        @if ($this->invitingGuest)
            <flux:input wire:model="accessUntil" :label="__('Access until')" :description="__('Optional. The Guest becomes inactive after this date.')" type="date" :min="today()->toDateString()" data-test="access-until-input" />
        @endif

        <div class="flex items-center gap-4">
            <flux:button variant="primary" type="submit" data-test="send-invitation-button">
                {{ __('Send invitation') }}
            </flux:button>

            <flux:link :href="route('ensembles.admin.members', $ensemble)" wire:navigate>{{ __('Cancel') }}</flux:link>
        </div>
    </form>
</section>
