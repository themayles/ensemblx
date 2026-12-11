{{-- The boxes for adding or changing an event. Expects $ensemble, $this->groups and $this->people. --}}
<flux:input
    wire:model="title"
    :label="__('Event title')"
    type="text"
    required
    autofocus
    :placeholder="__('For example, Christmas concert')"
/>

<div class="grid gap-6 sm:grid-cols-2">
    <flux:select wire:model="type" :label="__('Event type')" data-test="event-type">
        @foreach (\App\Enums\EventType::cases() as $option)
            <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
        @endforeach
    </flux:select>

    <flux:select wire:model="status" :label="__('Event status')" data-test="event-status">
        @foreach (\App\Enums\EventStatus::cases() as $option)
            <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
        @endforeach
    </flux:select>
</div>

<flux:input wire:model="date" :label="__('Event date')" type="date" required />

<div class="grid gap-6 sm:grid-cols-3">
    <flux:input wire:model="arrive_time" :label="__('Event arrival time')" :badge="__('Optional')" type="time" />
    <flux:input wire:model="start_time" :label="__('Event start time')" type="time" required />
    <flux:input wire:model="finish_time" :label="__('Event finish time')" :badge="__('Optional')" type="time" />
</div>

<flux:input
    wire:model="place"
    :label="__('Event place')"
    :description="__('The address. We\'ll turn it into a Google Maps link.')"
    type="text"
    required
    :placeholder="__('For example, Bendigo Town Hall, Hargreaves St, Bendigo')"
/>

<flux:input
    wire:model="uniform"
    :label="__('Event uniform')"
    :badge="__('Optional')"
    type="text"
    :placeholder="__('For example, black top, black pants')"
/>

<flux:textarea
    wire:model="notes"
    :label="__('Event notes')"
    :badge="__('Optional')"
    rows="4"
    :placeholder="__('Anything else people should know')"
/>

<div class="rounded-2xl bg-zinc-50 p-6 dark:bg-zinc-900/40" data-test="who-for">
    <flux:heading size="lg" level="3" class="font-bold!">{{ __('Who is it for?') }}</flux:heading>
    <flux:text class="mt-1">{{ __('Pick groups, people, or both. Anyone who joins a group later sees its events too.') }}</flux:text>

    <div class="mt-5 space-y-3">
        <flux:text class="text-sm font-semibold text-zinc-700! dark:text-zinc-200!">{{ __('Groups') }}</flux:text>
        @forelse ($this->groups as $group)
            <flux:checkbox
                wire:key="group-{{ $group->id }}"
                wire:model="group_ids"
                :value="(string) $group->id"
                :label="$group->name"
                data-test="event-group"
            />
        @empty
            <flux:text>{{ __('No groups yet.') }}</flux:text>
        @endforelse
    </div>

    <div class="mt-6 space-y-3">
        <flux:text class="text-sm font-semibold text-zinc-700! dark:text-zinc-200!">{{ __('People on their own') }}</flux:text>
        @foreach ($this->people as $person)
            <flux:checkbox
                wire:key="person-{{ $person->membership->id }}"
                wire:model="membership_ids"
                :value="(string) $person->membership->id"
                :label="$person->name"
                data-test="event-person"
            />
        @endforeach
    </div>

    <flux:error name="group_ids" class="mt-4" />
</div>
