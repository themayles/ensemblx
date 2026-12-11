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
        <x-pages::admin.layout :ensemble="$ensemble" tab="members" subtab="admin.members" :heading="__('Members')" :subheading="__('How often each person came. Rehearsals, performances and meetings count, once someone has ticked who came.')">
            <div class="-mx-2 overflow-x-auto">
                <table class="w-full text-sm" data-test="admin-members">
                    <thead>
                        <tr class="text-left text-xs text-zinc-500 dark:text-zinc-400">
                            <th class="px-2 pb-2 font-medium">{{ __('Name') }}</th>
                            @foreach (\App\Support\Attendance::WINDOWS as $days)
                                <th class="px-2 pb-2 text-right font-medium whitespace-nowrap">{{ __(':days days', ['days' => $days]) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200/70 dark:divide-zinc-700">
                        @foreach ($this->members as $member)
                            @php($ended = $member->membership->hasEnded($ensemble->timezone))
                            <tr wire:key="member-{{ $member->membership->id }}" data-test="admin-member">
                                <td class="px-2 py-3">
                                    <span class="flex items-center gap-3">
                                        <x-member-photo :name="$member->name" :url="$member->membership->photoUrl()" :class="$ended ? 'opacity-50' : ''" />
                                        <a href="{{ route('ensemble.members.show', $member->membership->id) }}" wire:navigate @class(['hover:underline underline-offset-4', 'text-zinc-700 dark:text-zinc-200' => ! $ended, 'text-zinc-400 dark:text-zinc-500' => $ended]) data-test="member-link">{{ $member->name }}</a>
                                    </span>
                                </td>
                                @foreach (\App\Support\Attendance::WINDOWS as $days)
                                    @php($tally = $this->attendance[$member->membership->id][$days])
                                    @php($percent = \App\Support\Attendance::percent($tally))
                                    <td class="px-2 py-3 text-right whitespace-nowrap tabular-nums" data-test="attendance-{{ $days }}">
                                        @if ($percent === null)
                                            <span class="text-xs text-zinc-400 dark:text-zinc-500">{{ __('No events') }}</span>
                                        @else
                                            <span class="text-zinc-700 dark:text-zinc-200" title="{{ __('Came to :came of :counted', $tally) }}">{{ $percent }}%</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-pages::admin.layout>
    @endif
</section>
