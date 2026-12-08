<?php

use App\Models\Ensemble;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('All ensembles')] class extends Component {
    /**
     * Every ensemble, with how many people belong to it.
     *
     * @return Collection<int, Ensemble>
     */
    #[Computed]
    public function ensembles(): Collection
    {
        return Ensemble::query()->withCount('users')->orderBy('name')->get();
    }
}; ?>

<section class="w-full">
    <div class="mb-6">
        <flux:heading size="xl" level="1">{{ __('All ensembles') }}</flux:heading>
        <flux:subheading>{{ __('Super admin') }} · {{ trans_choice(':count ensemble|:count ensembles', $this->ensembles->count()) }}</flux:subheading>
    </div>

    <table class="w-full text-start text-sm">
        <thead>
            <tr class="border-b border-zinc-200 dark:border-zinc-700">
                <th class="py-2 text-start font-medium">{{ __('Name') }}</th>
                <th class="py-2 text-start font-medium">{{ __('Members') }}</th>
                <th class="py-2 text-start font-medium">{{ __('Created') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($this->ensembles as $ensemble)
                <tr wire:key="ensemble-{{ $ensemble->id }}" class="border-b border-zinc-100 dark:border-zinc-800" data-test="ensemble-row-{{ $ensemble->id }}">
                    <td class="py-2">{{ $ensemble->name }}</td>
                    <td class="py-2">{{ $ensemble->users_count }}</td>
                    <td class="py-2">{{ $ensemble->created_at?->format('j M Y') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</section>
