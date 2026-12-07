<?php

use App\Models\Ensemble;
use App\Models\User;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Member')] class extends Component {
    public Ensemble $ensemble;

    public User $member;

    public function mount(): void
    {
        abort_unless($this->ensemble->users()->where('users.id', $this->member->id)->exists(), 404);
    }

    /**
     * Everything known about the member, as label => value. Add new fields here.
     * Access until only appears when the member has that date.
     *
     * @return array<string, string|null>
     */
    #[Computed]
    public function details(): array
    {
        $membership = $this->ensemble->users()->where('users.id', $this->member->id)->firstOrFail()->membership;

        $details = [
            __('Name') => $this->member->name,
            __('Email') => $this->member->email,
            __('Phone') => $this->member->phone,
            __('Town') => $this->member->town,
            __('Security level') => $membership->seclevel->label(),
            __('Committee') => $membership->is_committee ? __('Yes') : __('No'),
            __('Status') => $membership->hasAccess() ? __('Active') : __('Inactive'),
            __('Access until') => $membership->access_until?->toFormattedDateString(),
            __('Joined') => $membership->created_at?->toFormattedDateString(),
        ];

        if ($membership->access_until === null) {
            unset($details[__('Access until')]);
        }

        return $details;
    }
}; ?>

<section class="w-full max-w-2xl">
    <flux:heading size="xl" level="1">{{ $member->name }}</flux:heading>
    <flux:subheading class="mb-6">
        {{ $ensemble->name }} · {{ __('Admin') }} ·
        <flux:link :href="route('ensembles.admin.members', $ensemble)" wire:navigate>{{ __('Members') }}</flux:link>
    </flux:subheading>

    <dl class="divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
        @foreach ($this->details as $label => $value)
            <div class="grid grid-cols-3 gap-4 py-2">
                <dt class="font-medium">{{ $label }}</dt>
                <dd class="col-span-2">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
</section>
