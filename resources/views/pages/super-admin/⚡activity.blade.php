<?php

use App\Models\Ensemble;
use App\Models\Event;
use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Activitylog\Models\Activity;

new #[Layout('layouts.super-admin'), Title('Activity')] class extends Component {
    use WithPagination;

    /**
     * Everything that has happened in the app, newest first, 50 at a time.
     *
     * @return Paginator<int, Activity>
     */
    #[Computed]
    public function entries(): Paginator
    {
        return Activity::query()
            ->with([
                'causer',
                'subject' => fn (MorphTo $morphTo) => $morphTo->morphWith([
                    Group::class => ['ensemble'],
                    Event::class => ['ensemble'],
                    Membership::class => ['ensemble', 'user'],
                ]),
            ])
            ->latest('id')
            ->simplePaginate(50);
    }

    /**
     * The ensemble an entry is about, if any.
     */
    public function ensembleFor(Activity $entry): ?Ensemble
    {
        return match (true) {
            $entry->subject instanceof Ensemble => $entry->subject,
            $entry->subject instanceof Group, $entry->subject instanceof Event, $entry->subject instanceof Membership => $entry->subject->ensemble,
            default => null,
        };
    }

    /**
     * What the entry was done to, in words: a group's name or a person's name.
     */
    public function subjectLabel(Activity $entry): ?string
    {
        return match (true) {
            $entry->subject instanceof Group => __('Group').': '.$entry->subject->name,
            $entry->subject instanceof Event => __('Event').': '.$entry->subject->title,
            $entry->subject instanceof Membership => __('Person').': '.$entry->subject->user->name,
            $entry->subject instanceof User => __('Person').': '.$entry->subject->name,
            default => null,
        };
    }

    /**
     * The extra details saved with an entry, one "key: value" per line.
     */
    public function details(Activity $entry): string
    {
        return collect($entry->properties->all())
            ->map(fn (mixed $value, int|string $key) => $key.': '.(is_scalar($value) || $value === null ? var_export($value, true) : json_encode($value)))
            ->implode("\n");
    }
}; ?>

<section>
    <h1 class="mb-6 text-base font-bold">{{ __('Activity') }}</h1>

    @if ($this->entries->isEmpty())
        <p data-test="no-activity">{{ __('Nothing has happened yet.') }}</p>
    @else
        <table class="w-full border-collapse text-left align-top" data-test="activity-table">
            <thead>
                <tr class="border-b border-zinc-300 dark:border-zinc-700">
                    <th class="py-2 pr-4 font-bold">{{ __('When') }}</th>
                    <th class="py-2 pr-4 font-bold">{{ __('Who') }}</th>
                    <th class="py-2 pr-4 font-bold">{{ __('Ensemble') }}</th>
                    <th class="py-2 font-bold">{{ __('What happened') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($this->entries as $entry)
                    @php $ensemble = $this->ensembleFor($entry); @endphp
                    <tr class="border-b border-zinc-200 align-top dark:border-zinc-800" data-test="activity-row">
                        <td class="py-2 pr-4 whitespace-nowrap">{{ $entry->created_at?->timezone('Australia/Melbourne')->format('Y-m-d H:i') }}</td>
                        <td class="py-2 pr-4">
                            {{ $entry->causer?->name ?? ($entry->causer_id === null ? \App\Support\Maestro::NAME : __('Someone since deleted')) }}
                            @if ($entry->getProperty('impersonator'))
                                <span class="block text-zinc-500" data-test="impersonated-by">{{ __('done by :name', ['name' => $entry->getProperty('impersonator')]) }}</span>
                            @endif
                        </td>
                        <td class="py-2 pr-4">
                            @if ($ensemble)
                                <a href="{{ route('super-admin.ensembles.show', $ensemble) }}" wire:navigate class="underline">{{ $ensemble->name }}</a>
                            @else
                                -
                            @endif
                        </td>
                        <td class="py-2">
                            <p>{{ $entry->description }} <span class="text-zinc-500">[{{ $entry->log_name }}]</span></p>
                            @if ($label = $this->subjectLabel($entry))
                                <p class="text-zinc-500">{{ $label }}</p>
                            @endif
                            @if ($entry->properties->isNotEmpty())
                                <pre class="mt-1 whitespace-pre-wrap text-xs text-zinc-500" data-test="activity-details">{{ $this->details($entry) }}</pre>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="mt-6 flex gap-6">
            @unless ($this->entries->onFirstPage())
                <button type="button" wire:click="previousPage" class="cursor-pointer underline" data-test="newer">{{ __('Newer') }}</button>
            @endunless
            @if ($this->entries->hasMorePages())
                <button type="button" wire:click="nextPage" class="cursor-pointer underline" data-test="older">{{ __('Older') }}</button>
            @endif
        </div>
    @endif
</section>
