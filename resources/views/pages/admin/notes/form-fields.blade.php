<flux:input wire:model="title" :label="__('Title')" type="text" required autofocus data-test="note-title" />

<flux:textarea
    wire:model="body"
    :label="__('Note')"
    :description="__('Thoughts, lists, anything. Every admin and moderator can read and change it.')"
    rows="12"
    data-test="note-body"
/>
