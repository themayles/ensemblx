<?php

use App\Enums\Role;
use App\Models\Ensemble;
use App\Models\Group;
use App\Models\Membership;
use App\Support\Attendance;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Member')] class extends Component {
    public ?Ensemble $ensemble = null;

    public ?Membership $membership = null;

    /**
     * Only admins and moderators of the ensemble being looked at get in,
     * and only for people in that ensemble.
     */
    public function mount(Membership $membership): void
    {
        $ensemble = Auth::user()->currentEnsemble();

        if ($ensemble === null) {
            $this->redirectRoute('dashboard');

            return;
        }

        abort_unless(Gate::allows('viewAdmin', $ensemble), 404);
        abort_unless((int) $membership->ensemble_id === (int) $ensemble->id, 404);

        $this->ensemble = $ensemble;
        $this->membership = $membership->load('user', 'instruments', 'groups');
    }

    /**
     * How often they came, by window in days.
     *
     * @return array<int, array{came: int, counted: int}>
     */
    #[Computed]
    public function attendance(): array
    {
        return Attendance::forEnsemble($this->ensemble, collect([$this->membership]))[$this->membership->id];
    }

    /**
     * Everything known about this person, as label and value pairs. Null means not given.
     *
     * @return array<string, string|null>
     */
    #[Computed]
    public function details(): array
    {
        $membership = $this->membership;
        $timezone = $this->ensemble->timezone;

        $rows = [
            __('Role') => $membership->role->label(),
            __('Email') => $membership->user->email,
            __('Phone') => $membership->phone,
            __('Town') => $membership->town,
            __('Main instrument') => $membership->primary_instrument ? $membership->instrumentName($membership->primary_instrument) : null,
            __('Plays') => collect($membership->instrumentList())->map(fn ($instrument) => $membership->instrumentName($instrument))->join(', ') ?: null,
            __('Groups') => $membership->groups->sortBy('name')->map(fn (Group $group) => $group->name)->join(', ') ?: null,
            __('Joined') => \App\Support\Display::date($membership->created_at?->copy()->timezone($timezone)),
        ];

        if ($membership->role === Role::Guest) {
            $rows[__('Guest until')] = $membership->access_until
                ? \App\Support\Display::date($membership->access_until).($membership->hasEnded($timezone) ? ' ('.__('access ended').')' : '')
                : __('No end date');
        }

        $rows[__('Fun fact')] = $membership->fun_fact;

        return $rows;
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::admin.layout :ensemble="$ensemble" tab="members" :heading="$membership->user->name">
            <x-slot:action>
                <x-member-photo :name="$membership->user->name" :url="$membership->photoUrl()" size="xl" />
            </x-slot:action>

            <table class="w-full text-sm" data-test="member-details">
                <tbody class="divide-y divide-zinc-200/70 dark:divide-zinc-700">
                    @foreach ($this->details as $label => $value)
                        <tr data-test="detail">
                            <th class="w-40 py-3 pr-4 text-left align-top font-medium text-zinc-500 dark:text-zinc-400">{{ $label }}</th>
                            <td class="py-3 text-zinc-800 dark:text-zinc-100">
                                @if ($value === null)
                                    <span class="text-zinc-400 dark:text-zinc-500">{{ __('Not given') }}</span>
                                @elseif ($label === __('Email'))
                                    <a href="mailto:{{ $value }}" class="underline underline-offset-4">{{ $value }}</a>
                                @elseif ($label === __('Phone'))
                                    <a href="tel:{{ $value }}" class="underline underline-offset-4">{{ $value }}</a>
                                @else
                                    {{ $value }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    @foreach (\App\Support\Attendance::WINDOWS as $days)
                        @php($tally = $this->attendance[$days])
                        @php($percent = \App\Support\Attendance::percent($tally))
                        <tr data-test="attendance-{{ $days }}">
                            <th class="w-40 py-3 pr-4 text-left align-top font-medium text-zinc-500 dark:text-zinc-400">{{ __('Came, last :days days', ['days' => $days]) }}</th>
                            <td class="py-3 tabular-nums text-zinc-800 dark:text-zinc-100">
                                @if ($percent === null)
                                    <span class="text-zinc-400 dark:text-zinc-500">{{ __('No events') }}</span>
                                @else
                                    {{ __(':percent% (:came of :counted)', ['percent' => $percent, ...$tally]) }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="mt-8">
                <flux:button :href="route('admin.members')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to members') }}</flux:button>
            </div>
        </x-pages::admin.layout>
    @endif
</section>
