<?php

use App\Models\Ensemble;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Admin')] class extends Component {
    public Ensemble $ensemble;

    /**
     * There is no active/inactive membership status yet, so every current member counts.
     */
    #[Computed]
    public function activeMembers(): int
    {
        return $this->ensemble->users()->count();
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
            <flux:heading size="xl">{{ $this->activeMembers }}</flux:heading>
        </flux:card>
    </div>
</section>
