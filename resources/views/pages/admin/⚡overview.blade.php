<?php

use App\Enums\EventStatus;
use App\Models\Ensemble;
use App\Models\Event;
use App\Models\Membership;
use App\Support\ActivityFeed;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Overview')] class extends Component {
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
     * Everyone who can still get in: guests whose last day has passed don't count.
     */
    #[Computed]
    public function memberCount(): int
    {
        return Membership::query()
            ->where('ensemble_id', $this->ensemble->id)
            ->get()
            ->reject(fn (Membership $membership) => $membership->hasEnded($this->ensemble->timezone))
            ->count();
    }

    /**
     * Events from today on that aren't cancelled.
     */
    #[Computed]
    public function upcomingCount(): int
    {
        return Event::query()
            ->where('ensemble_id', $this->ensemble->id)
            ->where('status', '!=', EventStatus::Cancelled)
            ->whereDate('date', '>=', now($this->ensemble->timezone)->toDateString())
            ->count();
    }

    /**
     * Events in the 30 days before today that weren't cancelled.
     */
    #[Computed]
    public function recentCount(): int
    {
        $today = now($this->ensemble->timezone);

        return Event::query()
            ->where('ensemble_id', $this->ensemble->id)
            ->where('status', '!=', EventStatus::Cancelled)
            ->whereDate('date', '<', $today->toDateString())
            ->whereDate('date', '>=', $today->copy()->subDays(30)->toDateString())
            ->count();
    }

    /**
     * The last 10 things that happened in the ensemble.
     *
     * @return Collection<int, array{sentence: string, at: \Carbon\CarbonInterface|null}>
     */
    #[Computed]
    public function activity(): Collection
    {
        return ActivityFeed::recent($this->ensemble);
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::admin.layout :ensemble="$ensemble" tab="overview" :heading="__('At a glance')">
            <div class="flex flex-wrap gap-3" data-test="quick-actions">
                @can('invite', $ensemble)
                    <flux:button :href="route('admin.invite')" variant="primary" icon="envelope" wire:navigate data-test="quick-invite">{{ __('Invite a member') }}</flux:button>
                @endcan
                <flux:button :href="route('events.create')" icon="calendar" wire:navigate data-test="quick-event">{{ __('Add an event') }}</flux:button>
                <flux:button :href="route('admin.notes.create')" icon="pencil-square" wire:navigate data-test="quick-note">{{ __('Write a note') }}</flux:button>
            </div>

            <div class="mt-8 grid gap-4 sm:grid-cols-3" data-test="stats">
                <a href="{{ route('admin.members') }}" wire:navigate class="rounded-2xl border border-zinc-200/70 p-5 transition hover:border-accent dark:border-zinc-700" data-test="stat-members">
                    <div class="text-3xl font-black tabular-nums text-zinc-800 dark:text-white">{{ $this->memberCount }}</div>
                    <div class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ trans_choice('member|members', $this->memberCount) }}</div>
                </a>
                <a href="{{ route('admin.events') }}" wire:navigate class="rounded-2xl border border-zinc-200/70 p-5 transition hover:border-accent dark:border-zinc-700" data-test="stat-upcoming">
                    <div class="text-3xl font-black tabular-nums text-zinc-800 dark:text-white">{{ $this->upcomingCount }}</div>
                    <div class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ trans_choice('event coming up|events coming up', $this->upcomingCount) }}</div>
                </a>
                <a href="{{ route('admin.events.past') }}" wire:navigate class="rounded-2xl border border-zinc-200/70 p-5 transition hover:border-accent dark:border-zinc-700" data-test="stat-recent">
                    <div class="text-3xl font-black tabular-nums text-zinc-800 dark:text-white">{{ $this->recentCount }}</div>
                    <div class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ trans_choice('event in the last 30 days|events in the last 30 days', $this->recentCount) }}</div>
                </a>
            </div>

            <flux:heading level="3" class="mt-10 font-bold!">{{ __('Lately') }}</flux:heading>
            @if ($this->activity->isEmpty())
                <flux:text class="mt-2 text-base" data-test="no-activity">{{ __('Nothing has happened yet. It will show up here as it does.') }}</flux:text>
            @else
                <ul class="mt-3 divide-y divide-zinc-200/70 dark:divide-zinc-700" data-test="activity">
                    @foreach ($this->activity as $item)
                        <li class="flex items-baseline justify-between gap-4 py-2.5 text-sm" data-test="activity-item">
                            <span class="text-zinc-700 dark:text-zinc-200">{{ $item['sentence'] }}</span>
                            @if ($item['at'])
                                <span class="shrink-0 text-xs text-zinc-400 dark:text-zinc-500">{{ $item['at']->diffForHumans() }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-pages::admin.layout>
    @endif
</section>
