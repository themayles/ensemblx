<?php

use Closure;
use App\Actions\Invitations\SendInvitation;
use App\Enums\SecLevel;
use App\Models\Ensemble;
use Flux\Flux;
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
    public string $seclevel = '';

    /**
     * The security levels the current user may give.
     *
     * @return array<int, SecLevel>
     */
    #[Computed]
    public function seclevels(): array
    {
        return array_values(array_filter(
            SecLevel::cases(),
            fn (SecLevel $seclevel): bool => Gate::allows('assignSecLevel', [$this->ensemble, $seclevel]),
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

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'email', 'max:255',
                function (string $attribute, string $value, Closure $fail): void {
                    if ($this->ensemble->hasMemberWithEmail($value)) {
                        $fail(__('That person is already a member of this ensemble.'));
                    }
                },
            ],
            'seclevel' => ['required', Rule::in(array_map(fn (SecLevel $s): int => $s->value, $this->seclevels))],
        ], attributes: ['seclevel' => __('security level')]);

        $seclevel = SecLevel::from((int) $validated['seclevel']);

        $this->authorize('assignSecLevel', [$this->ensemble, $seclevel]);

        $sender->send($this->ensemble, Auth::user(), $validated['name'], $validated['email'], $seclevel);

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

        <flux:select wire:model="seclevel" :label="__('Security level')" :placeholder="__('Choose a security level')" required>
            @foreach ($this->seclevels as $option)
                <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        <div class="flex items-center gap-4">
            <flux:button variant="primary" type="submit" data-test="send-invitation-button">
                {{ __('Send invitation') }}
            </flux:button>

            <flux:link :href="route('ensembles.admin.members', $ensemble)" wire:navigate>{{ __('Cancel') }}</flux:link>
        </div>
    </form>
</section>
