<?php

use App\Enums\SecLevel;
use App\Exceptions\LastAdminException;
use App\Models\Ensemble;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Members')] class extends Component {
    public Ensemble $ensemble;

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function members(): Collection
    {
        return $this->ensemble->users()->orderBy('name')->get();
    }

    /**
     * The security levels the current user may give.
     *
     * @return array<int, SecLevel>
     */
    #[Computed]
    public function seclevels(): array
    {
        return array_values(array_filter(
            SecLevel::cases(),
            fn (SecLevel $seclevel): bool => Gate::allows('assignSecLevel', [$this->ensemble, $seclevel]),
        ));
    }

    public function makeInactive(int $userId): void
    {
        $this->manage($userId, fn (User $member) => $this->ensemble->setMemberActive($member, false),
            __(':name is now inactive.'));
    }

    public function reactivate(int $userId): void
    {
        $this->manage($userId, fn (User $member) => $this->ensemble->setMemberActive($member, true),
            __(':name is active again.'));
    }

    public function changeSecLevel(int $userId, int $seclevel): void
    {
        $level = SecLevel::from($seclevel);

        $this->authorize('assignSecLevel', [$this->ensemble, $level]);

        $this->manage($userId, fn (User $member) => $this->ensemble->changeSecLevel($member, $level),
            __(':name is now :level.', ['level' => $level->label()]));
    }

    public function setCommittee(int $userId, bool $committee): void
    {
        $this->manage($userId, fn (User $member) => $this->ensemble->setMemberCommittee($member, $committee),
            $committee ? __(':name is now on the committee.') : __(':name is no longer on the committee.'));
    }

    public function removeMember(int $userId): void
    {
        $this->manage($userId, fn (User $member) => $this->ensemble->removeMember($member),
            __(':name has been removed from the ensemble.'));
    }

    /**
     * Run a change to one member's membership, after checking the current
     * user may manage them, and report the outcome.
     *
     * @param  \Closure(User): void  $change
     */
    protected function manage(int $userId, \Closure $change, string $success): void
    {
        $this->authorize('administer', $this->ensemble);

        $member = $this->ensemble->users()->where('users.id', $userId)->firstOrFail();

        $this->authorize('manageMember', [$this->ensemble, $member]);

        try {
            $change($member);
        } catch (LastAdminException) {
            Flux::toast(variant: 'danger', text: __('An ensemble must always have at least one active admin.'));

            return;
        }

        Flux::toast(variant: 'success', text: str_replace(':name', $member->name, $success));

        if (Gate::denies('administer', $this->ensemble)) {
            $this->redirectRoute('dashboard', navigate: true);

            return;
        }

        unset($this->members);
    }
}; ?>

<section class="w-full">
    <div class="mb-6 flex items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ $ensemble->name }}</flux:heading>
            <flux:subheading>{{ __('Admin') }} · {{ __('Members') }}</flux:subheading>
        </div>

        <flux:button variant="primary" icon="user-plus" :href="route('ensembles.admin.members.invite', $ensemble)" wire:navigate data-test="invite-member-link">
            {{ __('Invite member') }}
        </flux:button>
    </div>

    <table class="w-full text-start text-sm">
        <thead>
            <tr class="border-b border-zinc-200 dark:border-zinc-700">
                <th class="py-2 text-start font-medium">{{ __('Name') }}</th>
                <th class="py-2"><span class="sr-only">{{ __('Committee') }}</span></th>
                <th class="py-2 text-start font-medium">{{ __('Security level') }}</th>
                <th class="py-2 text-start font-medium">{{ __('Status') }}</th>
                <th class="py-2"><span class="sr-only">{{ __('Actions') }}</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($this->members as $member)
                <tr wire:key="member-{{ $member->id }}" class="border-b border-zinc-100 dark:border-zinc-800">
                    <td class="py-2">
                        <flux:link :href="route('ensembles.admin.members.show', [$ensemble, $member])" wire:navigate>{{ $member->name }}</flux:link>
                    </td>
                    <td class="py-2">
                        @if ($member->membership->is_committee)
                            <flux:tooltip :content="__('Committee')">
                                <flux:icon.user-group variant="mini" class="text-zinc-500 dark:text-zinc-400" role="img" :aria-label="__('Committee')" data-test="committee-icon-{{ $member->id }}" />
                            </flux:tooltip>
                        @endif
                    </td>
                    <td class="py-2">{{ $member->membership->seclevel->label() }}</td>
                    <td class="py-2">
                        @if ($member->membership->hasAccess())
                            <flux:badge size="sm" color="green">{{ __('Active') }}</flux:badge>
                        @else
                            <flux:badge size="sm" color="zinc">{{ __('Inactive') }}</flux:badge>
                        @endif
                    </td>
                    <td class="py-2 text-end">
                        @can('manageMember', [$ensemble, $member])
                            <flux:dropdown position="bottom" align="end">
                                <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for :name', ['name' => $member->name])" data-test="member-actions-{{ $member->id }}" />

                                <flux:menu>
                                    <flux:menu.submenu :heading="__('Security level')">
                                        @foreach ($this->seclevels as $seclevel)
                                            <flux:menu.item
                                                wire:click="changeSecLevel({{ $member->id }}, {{ $seclevel->value }})"
                                                :icon="$member->membership->seclevel === $seclevel ? 'check' : null"
                                            >
                                                {{ $seclevel->label() }}
                                            </flux:menu.item>
                                        @endforeach
                                    </flux:menu.submenu>

                                    @if ($member->membership->is_committee)
                                        <flux:menu.item icon="user-group" wire:click="setCommittee({{ $member->id }}, false)">{{ __('Remove from committee') }}</flux:menu.item>
                                    @else
                                        <flux:menu.item icon="user-group" wire:click="setCommittee({{ $member->id }}, true)">{{ __('Add to committee') }}</flux:menu.item>
                                    @endif

                                    @if ($member->membership->hasAccess())
                                        <flux:menu.item icon="pause-circle" wire:click="makeInactive({{ $member->id }})" wire:confirm="{{ __('Make :name inactive?', ['name' => $member->name]) }}">{{ __('Make inactive') }}</flux:menu.item>
                                    @else
                                        <flux:menu.item icon="play-circle" wire:click="reactivate({{ $member->id }})">{{ __('Reactivate') }}</flux:menu.item>
                                    @endif

                                    <flux:menu.separator />

                                    <flux:menu.item variant="danger" icon="user-minus" wire:click="removeMember({{ $member->id }})" wire:confirm="{{ __('Remove :name from :ensemble? Their account is kept.', ['name' => $member->name, 'ensemble' => $ensemble->name]) }}">{{ __('Remove from ensemble') }}</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        @endcan
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</section>
