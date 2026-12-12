<?php

use App\Models\Ensemble;
use App\Support\ActiveMembers;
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
     * People from your bands who were in ensemblx in the last 24 hours.
     *
     * @return Collection<int, array{name: string, photo: ?string}>
     */
    #[Computed]
    public function people(): Collection
    {
        return ActiveMembers::for(Auth::user(), $this->ensemble);
    }
}; ?>

<section data-test="home-active">
    <flux:heading size="xl" level="2" class="text-xl! font-extrabold! tracking-tight! sm:text-2xl!">{{ __('Active in the last 24 hours') }}</flux:heading>

    @if ($this->people->isEmpty())
        <flux:text class="mt-2 text-base" data-test="home-active-empty">{{ __('Nobody else has popped in today. Yet.') }}</flux:text>
    @else
        <ul class="mt-4 flex flex-wrap gap-2">
            @foreach ($this->people as $person)
                <li title="{{ $person['name'] }}" data-test="home-active-person">
                    <x-member-photo :name="$person['name']" :url="$person['photo']" size="lg" />
                    <span class="sr-only">{{ $person['name'] }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</section>
