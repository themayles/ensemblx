<?php

use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Member')] class extends Component {
    public Ensemble $ensemble;

    public User $member;

    public string $accessUntil = '';

    public function mount(): void
    {
        abort_unless($this->ensemble->users()->where('users.id', $this->member->id)->exists(), 404);

        $this->accessUntil = $this->membership()->access_until?->toDateString() ?? '';
    }

    protected function membership(): Membership
    {
        return $this->ensemble->users()->where('users.id', $this->member->id)->firstOrFail()->membership;
    }

    /**
     * Whether the current user may change this member's access until date:
     * the member is a Guest they may manage.
     */
    #[Computed]
    public function canEditAccessUntil(): bool
    {
        return $this->membership()->seclevel === SecLevel::Guest
            && Gate::allows('manageMember', [$this->ensemble, $this->member]);
    }

    /**
     * Set or clear the Guest's access until date. Leaving it empty clears it.
     */
    public function saveAccessUntil(): void
    {
        $this->authorize('administer', $this->ensemble);
        $this->authorize('manageMember', [$this->ensemble, $this->member]);

        abort_unless($this->membership()->seclevel === SecLevel::Guest, 403);

        $this->validate([
            'accessUntil' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], attributes: ['accessUntil' => __('access until')]);

        $this->ensemble->setMemberAccessUntil($this->member, $this->accessUntil === '' ? null : Carbon::parse($this->accessUntil));

        unset($this->details);

        Flux::toast(variant: 'success', text: __('Access until saved.'));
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
        $membership = $this->membership();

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

    @if ($this->canEditAccessUntil)
        <form wire:submit="saveAccessUntil" class="mt-6 flex items-end gap-4" data-test="access-until-form">
            <flux:input wire:model="accessUntil" :label="__('Access until')" :description="__('Leave empty for no end date.')" type="date" :min="today()->toDateString()" />

            <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
        </form>
    @endif
</section>
