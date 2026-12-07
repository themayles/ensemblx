<?php

use App\Enums\SecLevel;
use App\Models\Ensemble;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Admin')] class extends Component {
    public Ensemble $ensemble;

    /**
     * The members stat figures, label => count, leaving out any that are zero.
     * Active and inactive members exclude Guests; Guests counts active Guests only.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function memberStats(): array
    {
        $count = fn (bool $active, string $operator) => $this->ensemble->users()
            ->wherePivot('is_active', $active)
            ->wherePivot('seclevel', $operator, SecLevel::Guest->value)
            ->count();

        return array_filter([
            __('Active members') => $count(true, '!='),
            __('Inactive members') => $count(false, '!='),
            __('Guests') => $count(true, '='),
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
