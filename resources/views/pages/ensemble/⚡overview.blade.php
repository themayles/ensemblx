<?php

use App\Models\Ensemble;
use App\Models\Quote;
use App\Support\RandomQuote;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Overview')] class extends Component {
    public ?Ensemble $ensemble = null;

    /**
     * Show the overview of the ensemble the person is looking at.
     * Someone in no ensemble goes home.
     */
    public function mount(): void
    {
        $this->ensemble = Auth::user()->currentEnsemble();

        if ($this->ensemble === null) {
            $this->redirectRoute('dashboard');
        }
    }

    /**
     * One quote from this band, picked at random each visit.
     */
    #[Computed]
    public function quote(): ?Quote
    {
        return $this->ensemble === null ? null : RandomQuote::for(Auth::user(), $this->ensemble);
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::ensemble.layout :ensemble="$ensemble" tab="overview" :bare="true">
            <x-overview :ensemble="$ensemble" :quote="$this->quote" />
        </x-pages::ensemble.layout>
    @endif
</section>
