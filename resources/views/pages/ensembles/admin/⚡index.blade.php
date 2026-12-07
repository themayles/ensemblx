<?php

use App\Enums\SecLevel;
use App\Models\Ensemble;
use App\Models\Membership;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Admin')] class extends Component {
    public Ensemble $ensemble;

    /**
     * The members stat figures, label => count, leaving out any that are zero.
     * Active and inactive members exclude Guests; Guests counts Guests with
     * access only, so a Guest past their access until date is not counted.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function memberStats(): array
    {
        $members = fn () => $this->ensemble->users()->wherePivot('seclevel', '!=', SecLevel::Guest->value);

        return array_filter([
            __('Active members') => $members()->wherePivot('is_active', true)->count(),
            __('Inactive members') => $members()->wherePivot('is_active', false)->count(),
            __('Guests') => $this->ensemble->users()
                ->wherePivot('seclevel', SecLevel::Guest->value)
                ->where(Membership::givesAccess())
                ->count(),
        ], fn (int $figure): bool => $figure > 0);
    }
}; ?>

<section class="w-full">
    <div class="mb-6">
        <flux:heading size="xl" level="1">{{ $ensemble->name }}</flux:heading>
        <flux:subheading>{{ __('Admin') }}</flux:subheading>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <flux:card class="space-y-3" data-test="members-stat">
            @foreach ($this->memberStats as $label => $figure)
                <div>
                    <flux:text>{{ $label }}</flux:text>
                    <flux:heading size="xl">{{ $figure }}</flux:heading>
                </div>
            @endforeach
        </flux:card>
    </div>
</section>
