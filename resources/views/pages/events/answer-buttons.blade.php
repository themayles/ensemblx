{{-- The yes and no buttons. Expects $event, $mine (EventAnswer or null) and $action (the wire:click method call prefix). --}}
{{-- On a phone the two buttons share the full width and are thumb sized (44px). --}}
<div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center" data-test="answer-buttons">
    <flux:button
        size="sm"
        class="min-h-11 w-full sm:min-h-0 sm:w-auto"
        icon="check"
        :variant="$mine === \App\Enums\EventAnswer::Yes ? 'primary' : 'filled'"
        :color="$mine === \App\Enums\EventAnswer::Yes ? 'green' : null"
        wire:click="{{ $action }}'yes')"
        data-test="answer-yes"
        aria-pressed="{{ $mine === \App\Enums\EventAnswer::Yes ? 'true' : 'false' }}"
    >
        {{ __('I\'ll be there') }}
    </flux:button>

    <flux:button
        size="sm"
        class="min-h-11 w-full sm:min-h-0 sm:w-auto"
        icon="x-mark"
        :variant="$mine === \App\Enums\EventAnswer::No ? 'primary' : 'filled'"
        :color="$mine === \App\Enums\EventAnswer::No ? 'red' : null"
        wire:click="{{ $action }}'no')"
        data-test="answer-no"
        aria-pressed="{{ $mine === \App\Enums\EventAnswer::No ? 'true' : 'false' }}"
    >
        {{ __('Can\'t make it') }}
    </flux:button>
</div>
