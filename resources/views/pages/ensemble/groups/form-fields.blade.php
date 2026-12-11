<flux:input
    wire:model="name"
    :label="__('Group name')"
    type="text"
    required
    autofocus
    :placeholder="__('For example, Saxophones')"
/>

<flux:textarea
    wire:model="description"
    :label="__('What is it for?')"
    :description="__('Optional. A line or two so people know why the group exists.')"
    rows="3"
    :placeholder="__('For example, everyone who plays a saxophone')"
/>

<flux:checkbox
    wire:model="is_public"
    :label="__('Everyone in the :ensemble can see this group', ['ensemble' => ($ensemble ?? $group->ensemble)->word()])"
    :description="__('If you untick this, only admins, moderators and the people in the group can see it.')"
    data-test="is-public"
/>
