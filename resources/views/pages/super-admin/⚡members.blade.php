<?php

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('All members')] class extends Component {
    /**
     * Every user, with the ensembles they belong to.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function members(): Collection
    {
        return User::query()
            ->with(['ensembles' => fn ($query) => $query->orderBy('name')])
            ->orderBy('name')
            ->get();
    }
}; ?>

<section class="w-full">
    <div class="mb-6">
        <flux:heading size="xl" level="1">{{ __('All members') }}</flux:heading>
        <flux:subheading>{{ __('Super admin') }} · {{ trans_choice(':count person|:count people', $this->members->count()) }}</flux:subheading>
    </div>

    <table class="w-full text-start text-sm">
        <thead>
            <tr class="border-b border-zinc-200 dark:border-zinc-700">
                <th class="py-2 text-start font-medium">{{ __('Name') }}</th>
                <th class="py-2 text-start font-medium">{{ __('Email') }}</th>
                <th class="py-2 text-start font-medium">{{ __('Phone') }}</th>
                <th class="py-2 text-start font-medium">{{ __('Town') }}</th>
                <th class="py-2 text-start font-medium">{{ __('Ensembles') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($this->members as $member)
                <tr wire:key="member-{{ $member->id }}" class="border-b border-zinc-100 align-top dark:border-zinc-800" data-test="member-row-{{ $member->id }}">
                    <td class="py-2">{{ $member->name }}</td>
                    <td class="py-2">{{ $member->email }}</td>
                    <td class="py-2">{{ $member->phone }}</td>
                    <td class="py-2">{{ $member->town }}</td>
                    <td class="py-2">
                        @forelse ($member->ensembles as $ensemble)
                            <div>
                                {{ $ensemble->name }} · {{ $ensemble->membership->role->label() }}@if ($ensemble->membership->is_committee) · {{ __('Committee') }}@endif
                                @unless ($ensemble->membership->hasAccess())
                                    <flux:badge size="sm" color="zinc">{{ __('Inactive') }}</flux:badge>
                                @endunless
                            </div>
                        @empty
                            <flux:text>{{ __('None') }}</flux:text>
                        @endforelse
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</section>
