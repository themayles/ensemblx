<?php

use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\User;
use App\Support\Birthdays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    /**
     * Birthdays coming up in any of this person's ensembles, as far ahead as they look for events.
     *
     * @return Collection<int, array{user: User, membership: Membership, date: CarbonImmutable, days: int, ensembles: list<Ensemble>}>
     */
    #[Computed]
    public function birthdays(): Collection
    {
        return Birthdays::upcoming(Auth::user());
    }
}; ?>

<div>
    @if ($this->birthdays->isEmpty())
        <section class="rounded-2xl border border-zinc-200 px-6 py-8 text-center sm:px-8 dark:border-zinc-700" data-test="home-birthdays-empty">
            <flux:text class="mx-auto max-w-md text-base">
                {{ __('Birthdays of your members will appear here, if they add them via their profile.') }}
            </flux:text>
            <flux:link :href="route('member-profile.edit')" wire:navigate class="mt-2 inline-block font-semibold" data-test="home-birthdays-add">
                {{ __('Add your birthday') }}
            </flux:link>
        </section>
    @else
        <section data-test="home-birthdays">
            <flux:heading size="xl" level="2" class="text-xl! font-extrabold! tracking-tight! sm:text-2xl!">{{ __('Birthdays coming up') }}</flux:heading>

            <ul class="mt-4 grid gap-3 lg:grid-cols-2">
                @foreach ($this->birthdays as $birthday)
                    @php($isMe = $birthday['user']->is(Auth::user()))
                    <li
                        wire:key="birthday-{{ $birthday['user']->id }}"
                        @class([
                            'flex items-center gap-4 rounded-2xl border p-4 shadow-sm sm:px-6',
                            'border-orange-200 bg-orange-50 dark:border-orange-900 dark:bg-orange-950/40' => $birthday['days'] === 0,
                            'border-zinc-200/70 bg-white dark:border-zinc-700 dark:bg-zinc-800' => $birthday['days'] !== 0,
                        ])
                        data-test="birthday"
                    >
                        <x-member-photo :name="$birthday['user']->name" :url="$birthday['membership']->photoUrl()" size="lg" />
                        <div class="min-w-0 flex-1">
                            @if ($birthday['days'] === 0)
                                <p class="text-lg font-bold" data-test="birthday-today">
                                    {{ $isMe ? __('Happy birthday, :name!', ['name' => $birthday['user']->first_name]) : __('It\'s :name\'s birthday today!', ['name' => $birthday['user']->first_name]) }}
                                    <span aria-hidden="true">🎂</span>
                                </p>
                                <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ $isMe ? __('From all of us.') : $birthday['user']->name }}</p>
                            @else
                                <p class="font-bold">{{ $isMe ? __('You') : $birthday['user']->name }}</p>
                                <p class="text-sm text-zinc-600 dark:text-zinc-300" data-test="birthday-when">
                                    {{ $birthday['date']->format('l j F') }}
                                    <span class="text-zinc-500 dark:text-zinc-400">{{ trans_choice('{1} (tomorrow)|[2,*] (in :count days)', $birthday['days'], ['count' => $birthday['days']]) }}</span>
                                </p>
                            @endif
                        </div>
                        <div class="flex shrink-0 flex-wrap justify-end gap-1">
                            @foreach ($birthday['ensembles'] as $ensemble)
                                <flux:badge size="sm" color="orange" data-test="birthday-ensemble">{{ $ensemble->short_name ?: $ensemble->name }}</flux:badge>
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
