<?php

use App\Enums\EnsembleType;
use App\Models\Ensemble;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.super-admin'), Title('Ensemble')] class extends Component {
    public Ensemble $ensemble;

    /**
     * Everyone in the ensemble, A to Z by first name.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function members(): Collection
    {
        return $this->ensemble->users()
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
    }

    /**
     * Every group in the ensemble, private ones too, with who is in each.
     * All Members comes first, then A to Z.
     *
     * @return Collection<int, Group>
     */
    #[Computed]
    public function groups(): Collection
    {
        return $this->ensemble->groups()
            ->with('memberships.user')
            ->orderByDesc('is_all_members')
            ->orderBy('name')
            ->get();
    }

    /**
     * The ensemble's type as people see it, using their own words for Other.
     */
    #[Computed]
    public function typeLabel(): string
    {
        return $this->ensemble->type === EnsembleType::Other && filled($this->ensemble->type_other)
            ? $this->ensemble->type_other
            : $this->ensemble->type->label();
    }
}; ?>

<section>
    <p class="mb-4"><a href="{{ route('super-admin.ensembles') }}" wire:navigate class="underline">{{ __('All ensembles') }}</a></p>

    <h1 class="mb-6 text-base font-bold" data-test="ensemble-name">{{ $ensemble->name }}</h1>

    <h2 class="mb-3 font-bold">{{ __('Settings') }}</h2>

    <dl class="mb-10 grid grid-cols-[12rem_1fr] gap-x-4 gap-y-1" data-test="ensemble-settings">
        <dt class="text-zinc-500">{{ __('Short name') }}</dt>
        <dd>{{ $ensemble->short_name }}</dd>
        <dt class="text-zinc-500">{{ __('Type') }}</dt>
        <dd>{{ $this->typeLabel }}</dd>
        <dt class="text-zinc-500">{{ __('Town') }}</dt>
        <dd>{{ $ensemble->town }}, {{ $ensemble->state }}</dd>
        <dt class="text-zinc-500">{{ __('Time zone') }}</dt>
        <dd>{{ $ensemble->timezone }}</dd>
        <dt class="text-zinc-500">{{ __('Contact person') }}</dt>
        <dd>{{ $ensemble->contactPerson()?->name ?? '-' }}</dd>
        <dt class="text-zinc-500">{{ __('Musical Director') }}</dt>
        <dd data-test="musical-director">{{ $ensemble->musicalDirectorName() ?? '-' }}</dd>
        <dt class="text-zinc-500">{{ __('Ensemble email') }}</dt>
        <dd>{{ $ensemble->email ?? '-' }}</dd>
        <dt class="text-zinc-500">{{ __('Rehearsal address') }}</dt>
        <dd class="whitespace-pre-line">{{ $ensemble->rehearsal_address ?? '-' }}</dd>
        <dt class="text-zinc-500">{{ __('Logo') }}</dt>
        <dd>
            @if ($ensemble->logo_path)
                <img src="{{ $ensemble->logoUrl() }}" alt="" class="size-12 object-contain" data-test="ensemble-logo" />
            @else
                -
            @endif
        </dd>
        <dt class="text-zinc-500">{{ __('Started') }}</dt>
        <dd>{{ $ensemble->created_at?->timezone('Australia/Melbourne')->format('Y-m-d H:i') }}</dd>
    </dl>

    <h2 class="mb-3 font-bold">{{ __('Members') }} ({{ $this->members->count() }})</h2>

    <table class="mb-10 w-full border-collapse text-left" data-test="members-table">
        <thead>
            <tr class="border-b border-zinc-300 dark:border-zinc-700">
                <th class="py-2 pr-4 font-bold">{{ __('Name') }}</th>
                <th class="py-2 pr-4 font-bold">{{ __('Email') }}</th>
                <th class="py-2 pr-4 font-bold">{{ __('Role') }}</th>
                <th class="py-2 pr-4 font-bold">{{ __('Joined') }}</th>
                <th class="py-2"><span class="sr-only">{{ __('Sign in as') }}</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($this->members as $member)
                <tr class="border-b border-zinc-200 dark:border-zinc-800" data-test="member-row">
                    <td class="py-2 pr-4">{{ $member->name }}</td>
                    <td class="py-2 pr-4">{{ $member->email }}</td>
                    <td class="py-2 pr-4">{{ $member->membership->role->label() }}</td>
                    <td class="py-2 pr-4">{{ $member->membership->created_at?->timezone('Australia/Melbourne')->format('Y-m-d') }}</td>
                    <td class="py-2 text-right">
                        @unless ($member->is_super_admin)
                            <form method="POST" action="{{ route('super-admin.impersonate', [$ensemble, $member]) }}">
                                @csrf
                                <button type="submit" class="cursor-pointer underline" data-test="impersonate">{{ __('Sign in as') }}</button>
                            </form>
                        @endunless
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2 class="mb-3 font-bold">{{ __('Groups') }} ({{ $this->groups->count() }})</h2>

    @if ($this->groups->isEmpty())
        <p data-test="no-groups">{{ __('No groups yet.') }}</p>
    @else
        <div class="space-y-6" data-test="groups-list">
            @foreach ($this->groups as $group)
                <div class="border-l-2 border-zinc-300 pl-4 dark:border-zinc-700" data-test="group">
                    <p>
                        <span class="font-bold">{{ $group->name }}</span>
                        <span class="text-zinc-500">[{{ $group->is_public ? __('public') : __('private') }}]</span>
                        <span class="text-zinc-500">({{ $group->memberships->count() }})</span>
                    </p>
                    @if (filled($group->description))
                        <p class="mt-1 whitespace-pre-line text-zinc-500">{{ $group->description }}</p>
                    @endif
                    <p class="mt-1">
                        {{ $group->memberships->map(fn ($membership) => $membership->user->name)->sort()->implode(', ') ?: __('Nobody yet.') }}
                    </p>
                </div>
            @endforeach
        </div>
    @endif
</section>
