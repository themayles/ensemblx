<x-mail::message>
# {{ __('Hi :name,', ['name' => $firstName]) }}

{{ __(':ensemble has an event coming up. Will you be there?', ['ensemble' => $ensemble->name]) }}

**{{ $event->title }}** ({{ $event->type->label() }}@if ($event->status === \App\Enums\EventStatus::Tbc), {{ __('TBC') }}@endif)

{{ __('When') }}: {{ \App\Support\Display::date($event->date) }}@if ($event->arrive_time), {{ __('arrive :time', ['time' => \App\Support\Display::time($event->arrive_time)]) }}@endif, {{ __('start :time', ['time' => \App\Support\Display::time($event->start_time)]) }}@if ($event->finish_time), {{ __('finish :time', ['time' => \App\Support\Display::time($event->finish_time)]) }}@endif

{{ __('Where') }}: [{{ $event->place }}]({{ $event->mapUrl() }})

@if ($event->uniform)
{{ __('What to wear') }}: {{ $event->uniform }}

@endif
@if ($event->notes)
{{ $event->notes }}

@endif
<x-mail::button :url="$yesUrl" color="success">
{{ __('I\'ll be there') }}
</x-mail::button>

<x-mail::button :url="$noUrl" color="error">
{{ __('Can\'t make it') }}
</x-mail::button>

{{ __('No need to log in. These buttons are just for you, so please don\'t forward this email.') }}
</x-mail::message>
