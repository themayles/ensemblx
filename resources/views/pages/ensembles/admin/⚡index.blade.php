<?php

use App\Enums\SecLevel;
use App\Models\Ensemble;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Admin')] class extends Component {
    public Ensemble $ensemble;

    /**
     * Current members other than Guests. There is no active/inactive membership status yet,
     * so every current membership counts as active.
     */
    #[Computed]
    public function activeMembers(): int
    {
        return $this->ensemble->users()->wherePivot('seclevel', '!=', SecLevel::Guest->value)->count();
    }

    /**
     * Current Guests, shown as an aside to the Active members stat.
     */
    #[Computed]
    public function guests(): int
    {
        return $this->ensemble->users()->wherePivot('seclevel', SecLevel::Guest->value)->count();
    }
}; ?>

<section class="w-full">
    <div class="mb-6">
        <flux:heading size="xl" level="1">{{ $ensemble->name }}</flux:heading>
        <flux:subheading>{{ __('Admin') }}</flux:subheading>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <flux:card class="space-y-2" data-test="active-members-stat">
            <flux:text>{{ __('Active members') }}</flux:text>
            <div class="flex items-baseline gap-2">
                <flux:heading size="xl" data-test="active-members-count">{{ $this->activeMembers }}</flux:heading>
                @if ($this->guests > 0)
                    <flux:text size="sm" data-test="guests-aside">+ {{ trans_choice(':count guest|:count guests', $this->guests) }}</flux:text>
                @endif
            </div>
        </flux:card>
    </div>
</section>
