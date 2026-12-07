<?php

use App\Models\Ensemble;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Members')] class extends Component {
    public Ensemble $ensemble;

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function members(): Collection
    {
        return $this->ensemble->users()->orderBy('name')->get();
    }
}; ?>

<section class="w-full">
    <div class="mb-6 flex items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ $ensemble->name }}</flux:heading>
            <flux:subheading>{{ __('Admin') }} · {{ __('Members') }}</flux:subheading>
        </div>

        <flux:button variant="primary" icon="user-plus" :href="route('ensembles.admin.members.invite', $ensemble)" wire:navigate data-test="invite-member-link">
            {{ __('Invite member') }}
        </flux:button>
    </div>

    <table class="w-full text-start text-sm">
        <thead>
            <tr class="border-b border-zinc-200 dark:border-zinc-700">
                <th class="py-2 text-start font-medium">{{ __('Name') }}</th>
                <th class="py-2 text-start font-medium">{{ __('Email') }}</th>
                <th class="py-2 text-start font-medium">{{ __('Phone') }}</th>
                <th class="py-2 text-start font-medium">{{ __('Town') }}</th>
                <th class="py-2 text-start font-medium">{{ __('Security level') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($this->members as $member)
                <tr wire:key="member-{{ $member->id }}" class="border-b border-zinc-100 dark:border-zinc-800">
                    <td class="py-2">{{ $member->name }}</td>
                    <td class="py-2">{{ $member->email }}</td>
                    <td class="py-2">{{ $member->phone }}</td>
                    <td class="py-2">{{ $member->town }}</td>
                    <td class="py-2">{{ $member->membership->seclevel->label() }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</section>
