<?php

use App\Models\Ensemble;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.super-admin'), Title('Ensembles')] class extends Component {
    /**
     * Every ensemble in the app, A to Z, with how many people are in each.
     *
     * @return Collection<int, Ensemble>
     */
    #[Computed]
    public function ensembles(): Collection
    {
        return Ensemble::query()
            ->withCount('users')
            ->orderBy('name')
            ->get();
    }
}; ?>

<section>
    <h1 class="mb-6 text-base font-bold">{{ __('Ensembles') }} ({{ $this->ensembles->count() }})</h1>

    @if ($this->ensembles->isEmpty())
        <p data-test="no-ensembles">{{ __('No ensembles yet.') }}</p>
    @else
        <table class="w-full border-collapse text-left" data-test="ensembles-table">
            <thead>
                <tr class="border-b border-zinc-300 dark:border-zinc-700">
                    <th class="py-2 pr-4 font-bold">{{ __('Name') }}</th>
                    <th class="py-2 pr-4 font-bold">{{ __('Type') }}</th>
                    <th class="py-2 pr-4 font-bold">{{ __('Town') }}</th>
                    <th class="py-2 pr-4 text-right font-bold">{{ __('Members') }}</th>
                    <th class="py-2 font-bold">{{ __('Started') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($this->ensembles as $ensemble)
                    <tr class="border-b border-zinc-200 dark:border-zinc-800" data-test="ensemble-row">
                        <td class="py-2 pr-4">
                            <a href="{{ route('super-admin.ensembles.show', $ensemble) }}" wire:navigate class="underline">{{ $ensemble->name }}</a>
                        </td>
                        <td class="py-2 pr-4">{{ $ensemble->type === \App\Enums\EnsembleType::Other && filled($ensemble->type_other) ? $ensemble->type_other : $ensemble->type->label() }}</td>
                        <td class="py-2 pr-4">{{ $ensemble->town }}, {{ $ensemble->state }}</td>
                        <td class="py-2 pr-4 text-right">{{ $ensemble->users_count }}</td>
                        <td class="py-2">{{ $ensemble->created_at?->timezone('Australia/Melbourne')->format('Y-m-d') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
