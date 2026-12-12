<?php

use App\Models\Ensemble;
use App\Support\RecentActivity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    /**
     * Set on a band's own overview page: only that band. Left empty on Home: all your bands.
     */
    #[Locked]
    public ?Ensemble $ensemble = null;

    /**
     * The friendly things that happened lately in all your bands.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function lines(): Collection
    {
        return RecentActivity::for(Auth::user(), $this->ensemble);
    }

    /**
     * Which band each line is from only needs saying when you are in more than one, as on the quote card.
     * Never on a band's own page, where it is always that band.
     */
    #[Computed]
    public function showBand(): bool
    {
        return $this->ensemble === null && Auth::user()->openEnsembles()->count() > 1;
    }
}; ?>

<section data-test="home-activity">
    <flux:heading size="xl" level="2" class="text-xl! font-extrabold! tracking-tight! sm:text-2xl!">{{ __('Recent activity') }}</flux:heading>

    @if ($this->lines->isEmpty())
        <flux:text class="mt-2 text-base" data-test="home-activity-empty">{{ $this->ensemble ? __('All quiet in :band for the last couple of weeks.', ['band' => $this->ensemble->name]) : __('All quiet in your bands for the last couple of weeks.') }}</flux:text>
    @else
        <ul class="mt-4 space-y-4">
            @foreach ($this->lines as $line)
                <li class="flex items-start gap-3" data-test="home-activity-line">
                    <x-member-photo :name="$line['name']" :url="$line['photo']" class="mt-0.5" />
                    <div class="min-w-0">
                        <flux:text class="text-base text-zinc-800! dark:text-zinc-100!">{{ $line['text'] }}</flux:text>
                        <div class="mt-0.5 flex flex-wrap items-center gap-2">
                            @if ($this->showBand)
                                <flux:badge size="sm" color="orange" data-test="home-activity-ensemble">{{ $line['ensemble']->short_name ?: $line['ensemble']->name }}</flux:badge>
                            @endif
                            <flux:text class="text-sm">{{ $line['when']->diffForHumans() }}</flux:text>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
