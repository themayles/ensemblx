<?php

use App\Models\Ensemble;
use App\Models\Membership;
use App\Support\Birthdays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Birthdays')] class extends Component {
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
     * Everyone's birthday, January to December, grouped by month.
     *
     * @return Collection<string, Collection<int, Membership>>
     */
    #[Computed]
    public function months(): Collection
    {
        return Birthdays::forEnsemble($this->ensemble)
            ->groupBy(fn (Membership $membership) => Birthdays::months()[$membership->user->birthday_month]);
    }

    /**
     * Today, in the ensemble's time zone, to spot a birthday that is today.
     */
    #[Computed]
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->ensemble->timezone)->startOfDay();
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::admin.layout :ensemble="$ensemble" tab="members" subtab="admin.birthdays" :heading="__('Members')" :subheading="__('Everyone who added a birthday, through the year. Just the day and month, never the year.')">
            @if ($this->months->isEmpty())
                <flux:text class="text-base" data-test="no-birthdays">{{ __('Nobody has added a birthday yet. Members can add theirs on their profile.') }}</flux:text>
            @else
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-test="birthday-list">
                    @foreach ($this->months as $month => $people)
                        <div class="rounded-2xl border border-zinc-200/70 p-5 dark:border-zinc-700" wire:key="month-{{ $month }}" data-test="birthday-month">
                            <flux:heading level="3" class="font-bold!">{{ $month }}</flux:heading>
                            <ul class="mt-3 space-y-2">
                                @foreach ($people as $person)
                                    @php($isToday = \App\Support\Birthdays::inYear($person->user->birthday_day, $person->user->birthday_month, $this->today->year, $this->ensemble->timezone)->equalTo($this->today))
                                    <li class="flex items-center gap-2 text-sm" data-test="birthday-person">
                                        <span class="w-6 shrink-0 text-right font-semibold tabular-nums text-zinc-500 dark:text-zinc-400">{{ $person->user->birthday_day }}</span>
                                        <x-member-photo :name="$person->user->name" :url="$person->photoUrl()" size="sm" />
                                        <a href="{{ route('admin.member', $person->id) }}" wire:navigate class="text-zinc-700 hover:underline underline-offset-4 dark:text-zinc-200">{{ $person->user->name }}</a>
                                        @if ($isToday)
                                            <flux:badge size="sm" color="orange" data-test="birthday-today">{{ __('Today') }} 🎂</flux:badge>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-pages::admin.layout>
    @endif
</section>
