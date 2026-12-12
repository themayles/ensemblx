<?php

use App\Models\Ensemble;
use App\Models\User;
use App\Support\Attendance;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Members')] class extends Component {
    public ?Ensemble $ensemble = null;

    /**
     * Only admins and moderators of the ensemble being looked at get in.
     */
    public function mount(): void
    {
        $ensemble = Auth::user()->currentEnsemble();

        if ($ensemble === null) {
            $this->redirectRoute('dashboard');

            return;
        }

        abort_unless(Gate::allows('viewAdmin', $ensemble), 404);

        $this->ensemble = $ensemble;
    }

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
     * How often each person came, by membership id and then window in days.
     *
     * @return array<int, array<int, array{came: int, counted: int}>>
     */
    #[Computed]
    public function attendance(): array
    {
        return Attendance::forEnsemble($this->ensemble, $this->members->map(fn (User $user) => $user->membership));
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::admin.layout :ensemble="$ensemble" tab="members" subtab="admin.members" :heading="__('Members')" :subheading="__('Tap someone to see everything about them.')">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-test="admin-members">
                @foreach ($this->members as $member)
                    @php($ended = $member->membership->hasEnded($ensemble->timezone))
                    @php($percent = \App\Support\Attendance::percent($this->attendance[$member->membership->id][30]))
                    <a
                        href="{{ route('admin.member', $member->membership->id) }}"
                        wire:navigate
                        wire:key="member-{{ $member->membership->id }}"
                        @class([
                            'flex items-center gap-4 rounded-2xl border border-zinc-200/70 bg-white p-5 shadow-sm transition hover:border-accent hover:shadow dark:border-zinc-700 dark:bg-zinc-800',
                            'opacity-60' => $ended,
                        ])
                        data-test="admin-member"
                    >
                        <x-member-photo :name="$member->name" :url="$member->membership->photoUrl()" size="lg" />
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-bold text-zinc-800 dark:text-white" data-test="member-name">{{ $member->name }}</div>
                            <div class="truncate text-sm text-zinc-500 dark:text-zinc-400" data-test="member-instrument">
                                @if ($ended)
                                    {{ __('Access ended') }}
                                @elseif ($member->membership->primary_instrument)
                                    {{ $member->membership->instrumentName($member->membership->primary_instrument) }}
                                @else
                                    {{ __('No main instrument yet') }}
                                @endif
                            </div>
                        </div>
                        <div class="shrink-0 text-right" data-test="attendance-30">
                            @if ($percent === null)
                                <div class="text-xs text-zinc-400 dark:text-zinc-500">{{ __('No events') }}</div>
                            @else
                                <div class="text-2xl font-black tabular-nums text-zinc-800 dark:text-white">{{ $percent }}%</div>
                            @endif
                            <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('last 30 days') }}</div>
                        </div>
                    </a>
                @endforeach
            </div>
        </x-pages::admin.layout>
    @endif
</section>
