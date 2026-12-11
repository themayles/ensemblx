<?php

use App\Enums\Instrument;
use App\Models\Ensemble;
use App\Models\Membership;
use App\Models\MembershipInstrument;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Instruments')] class extends Component {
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
     * Each instrument someone plays, in list order, with the people who play it A to Z.
     *
     * @return list<array{instrument: Instrument, players: list<Membership>}>
     */
    #[Computed]
    public function instruments(): array
    {
        $memberships = Membership::query()
            ->where('ensemble_id', $this->ensemble->id)
            ->with(['user', 'instruments'])
            ->get()
            ->sortBy(fn (Membership $membership) => [$membership->user->first_name, $membership->user->last_name]);

        $list = [];

        foreach (Instrument::cases() as $instrument) {
            $players = $memberships
                ->filter(fn (Membership $membership) => $membership->instruments->contains(fn (MembershipInstrument $row) => $row->instrument === $instrument))
                ->values()
                ->all();

            if ($players !== []) {
                $list[] = ['instrument' => $instrument, 'players' => $players];
            }
        }

        return $list;
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::admin.layout :ensemble="$ensemble" tab="members" subtab="admin.instruments" :heading="__('Members')" :subheading="__('Who plays what. Everyone is listed under every instrument they play.')">
            @if ($this->instruments === [])
                <flux:text class="text-base" data-test="no-instruments">{{ __('Nobody has added an instrument to their profile yet.') }}</flux:text>
            @else
                <div class="grid gap-4 sm:grid-cols-2" data-test="instrument-list">
                    @foreach ($this->instruments as $row)
                        <div class="rounded-2xl border border-zinc-200/70 p-5 dark:border-zinc-700" wire:key="instrument-{{ $row['instrument']->value }}" data-test="instrument">
                            <div class="flex items-baseline justify-between gap-2">
                                <flux:heading level="3" class="font-bold!">{{ $row['instrument']->label() }}</flux:heading>
                                <span class="text-xs text-zinc-500 dark:text-zinc-400" data-test="player-count">{{ trans_choice(':count person|:count people', count($row['players'])) }}</span>
                            </div>
                            <ul class="mt-3 space-y-2">
                                @foreach ($row['players'] as $player)
                                    <li class="flex items-center gap-2 text-sm" data-test="player">
                                        <x-member-photo :name="$player->user->name" :url="$player->photoUrl()" size="sm" />
                                        <a href="{{ route('ensemble.members.show', $player->id) }}" wire:navigate class="text-zinc-700 hover:underline underline-offset-4 dark:text-zinc-200">{{ $player->user->name }}</a>
                                        @if ($row['instrument'] === \App\Enums\Instrument::Other && filled($player->instrument_other))
                                            <span class="text-xs text-zinc-500 dark:text-zinc-400">({{ $player->instrument_other }})</span>
                                        @endif
                                        @if ($player->primary_instrument === $row['instrument'])
                                            <span class="inline-flex items-center rounded-md border border-zinc-300 px-1.5 py-0.5 text-xs text-zinc-500 dark:border-zinc-600 dark:text-zinc-400" data-test="main-instrument">{{ __('main') }}</span>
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
