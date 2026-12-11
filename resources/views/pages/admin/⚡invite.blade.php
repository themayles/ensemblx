<?php

use App\Actions\Invitations\SendInvitation;
use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Group;
use App\Models\Invitation;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Invite a member')] class extends Component {
    public ?Ensemble $ensemble = null;

    public string $first_name = '';
    public string $last_name = '';
    public string $email = '';
    public string $role = 'member';
    public string $access_until = '';

    /** @var array<int, string> Ids of the groups ticked. */
    public array $groups = [];

    /** The invitation being sent again, if this is a resend. */
    #[Locked]
    public ?int $resendId = null;

    /**
     * Admins and moderators of the ensemble being looked at can invite people.
     */
    public function mount(): void
    {
        $ensemble = Auth::user()->currentEnsemble();

        if ($ensemble === null) {
            $this->redirectRoute('dashboard');

            return;
        }

        abort_unless(Gate::allows('invite', $ensemble), 404);

        $this->ensemble = $ensemble;

        if (request()->filled('resend')) {
            $this->fillFromInvitation(request()->integer('resend'));
        }
    }

    /**
     * Start from an earlier invitation, so it can be changed before it goes again.
     */
    private function fillFromInvitation(int $id): void
    {
        $invitation = $this->ensemble->invitations()->find($id);

        abort_unless($invitation !== null && Gate::allows('resend', $invitation), 404);

        $this->resendId = $invitation->id;
        $this->first_name = $invitation->first_name;
        $this->last_name = $invitation->last_name;
        $this->email = $invitation->email;
        $this->role = $invitation->role->value;
        $this->access_until = $invitation->access_until?->toDateString() ?? '';
        $this->groups = $invitation->groups()->pluck('groups.id')->map(fn ($id) => (string) $id)->all();
    }

    /**
     * The invitation being sent again, if it can still be resent.
     */
    #[Computed]
    public function resending(): ?Invitation
    {
        if ($this->resendId === null) {
            return null;
        }

        $invitation = $this->ensemble->invitations()->find($this->resendId);

        return $invitation !== null && Gate::allows('resend', $invitation) ? $invitation : null;
    }

    /**
     * The roles this person may hand out.
     *
     * @return list<Role>
     */
    #[Computed]
    public function roles(): array
    {
        return Auth::user()->membershipOf($this->ensemble)?->role->invitableRoles() ?? [];
    }

    /**
     * The groups to choose from, A to Z. All Members fills itself, so it is not here.
     *
     * @return Collection<int, Group>
     */
    #[Computed]
    public function groupOptions(): Collection
    {
        return $this->ensemble->groups()
            ->where('is_all_members', false)
            ->orderBy('name')
            ->get();
    }

    public function send(SendInvitation $sender): void
    {
        Gate::authorize('invite', $this->ensemble);

        $ensemble = $this->ensemble;

        $validated = $this->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($ensemble) {
                    $alreadyIn = $ensemble->users()
                        ->whereRaw('lower(users.email) = ?', [mb_strtolower(trim((string) $value))])
                        ->exists();

                    if ($alreadyIn) {
                        $fail(__('This person is already in the :ensemble.', ['ensemble' => $ensemble->word()]));
                    }
                },
            ],
            'role' => ['required', Rule::in(array_map(fn (Role $role) => $role->value, $this->roles))],
            'access_until' => ['exclude_unless:role,guest', 'nullable', 'date', 'after_or_equal:'.now($ensemble->timezone)->toDateString()],
            'groups' => ['array'],
            'groups.*' => ['integer'],
        ], attributes: [
            'first_name' => __('first name'),
            'last_name' => __('last name'),
            'email' => __('email address'),
            'access_until' => __('last day'),
        ]);

        $invitation = $sender->send(
            $ensemble,
            Auth::user(),
            $validated['first_name'],
            $validated['last_name'],
            $validated['email'],
            Role::from($validated['role']),
            array_map('intval', $validated['groups']),
            $validated['access_until'] ?? null,
            $this->resending,
        );

        if ($this->resendId !== null) {
            Flux::toast(variant: 'success', text: __('Invitation sent to :name again.', ['name' => $invitation->name]));
            $this->redirectRoute('admin.invitations', navigate: true);

            return;
        }

        Flux::toast(variant: 'success', text: __('Invitation sent to :name.', ['name' => $invitation->name]));

        $this->reset('first_name', 'last_name', 'email', 'role', 'access_until', 'groups');
    }
}; ?>

<div class="mx-auto max-w-2xl space-y-8">
    @if ($ensemble)
        <div>
            <flux:heading size="xl" level="1" class="text-2xl! font-black! tracking-tight! sm:text-3xl!">{{ $resendId ? __('Send the invitation again') : __('Invite a member') }}</flux:heading>
            <flux:text class="mt-2 text-lg">{{ __('We\'ll email them a link to join :name.', ['name' => $ensemble->name]) }}</flux:text>
        </div>

        <div class="rounded-3xl border border-zinc-200/70 bg-white p-8 shadow-sm sm:p-10 dark:border-zinc-800 dark:bg-zinc-800">
            <form wire:submit="send" class="flex flex-col gap-6">
                <div class="grid gap-6 sm:grid-cols-2">
                    <flux:input wire:model="first_name" :label="__('First name')" type="text" required autofocus />
                    <flux:input wire:model="last_name" :label="__('Last name')" type="text" required />
                </div>

                <flux:input wire:model="email" :label="__('Email address')" type="email" required placeholder="email@example.com" />

                <flux:select wire:model.live="role" :label="__('Role')" data-test="role">
                    @foreach ($this->roles as $option)
                        <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                    @endforeach
                </flux:select>

                @if ($role === 'guest')
                    <flux:input
                        wire:model="access_until"
                        :label="__('Last day (optional)')"
                        :description="__('After this day they stay on the list but can\'t get in. Leave it empty if there is no end date.')"
                        type="date"
                        data-test="access-until"
                    />
                @endif

                @if ($this->groupOptions->isNotEmpty())
                    <flux:checkbox.group
                        wire:model="groups"
                        :label="__('Groups')"
                        :description="__('Optional. Everyone except guests joins All Members by themselves.')"
                        data-test="groups"
                    >
                        @foreach ($this->groupOptions as $group)
                            <flux:checkbox :value="$group->id" :label="$group->name" />
                        @endforeach
                    </flux:checkbox.group>
                @endif

                <div class="flex flex-col gap-3">
                    <flux:button type="submit" variant="primary" class="w-full" data-test="send-invitation-button">
                        {{ $resendId ? __('Send it again') : __('Send the invitation') }}
                    </flux:button>

                    <flux:button :href="route('admin.invitations')" variant="ghost" class="w-full" wire:navigate>
                        {{ __('Back to invitations') }}
                    </flux:button>
                </div>
            </form>
        </div>
    @endif
</div>
