<?php

use App\Enums\EnsembleType;
use App\Models\Ensemble;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Title('Settings')] class extends Component {
    use WithFileUploads;

    public ?Ensemble $ensemble = null;

    public string $name = '';
    public string $short_name = '';
    public string $type = '';
    public string $type_other = '';
    public string $contact_membership_id = '';
    public string $email = '';
    public string $timezone = '';
    public string $rehearsal_address = '';

    /** @var TemporaryUploadedFile|null */
    public $logo = null;

    /**
     * Admins and moderators of the ensemble being looked at can open the settings.
     */
    public function mount(): void
    {
        $ensemble = Auth::user()->currentEnsemble();

        if ($ensemble === null) {
            $this->redirectRoute('dashboard');

            return;
        }

        abort_unless(Gate::allows('viewSettings', $ensemble), 404);

        $this->ensemble = $ensemble;
        $this->fillFromEnsemble();
    }

    public function save(): void
    {
        Gate::authorize('updateSettings', $this->ensemble);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'short_name' => ['required', 'string', 'max:8'],
            'type' => ['required', Rule::enum(EnsembleType::class)],
            'type_other' => ['nullable', 'required_if:type,'.EnsembleType::Other->value, 'string', 'max:255'],
            'contact_membership_id' => ['nullable', Rule::exists('ensemble_user', 'id')->where('ensemble_id', $this->ensemble->id)],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'timezone' => ['required', 'timezone:all'],
            'rehearsal_address' => ['nullable', 'string', 'max:1000'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], attributes: [
            'short_name' => __('short name'),
            'type' => __('type of ensemble'),
            'type_other' => __('kind of ensemble'),
            'contact_membership_id' => __('contact person'),
            'timezone' => __('time zone'),
            'rehearsal_address' => __('rehearsal address'),
            'logo' => __('logo'),
        ]);

        $oldLogo = $this->ensemble->logo_path;
        $newLogo = ($validated['logo'] ?? null) !== null ? $validated['logo']->store('logos', 'public') : null;

        DB::transaction(function () use ($validated, $newLogo) {
            $this->ensemble->fill([
                'name' => $validated['name'],
                'short_name' => $validated['short_name'],
                'type' => $validated['type'],
                'type_other' => $validated['type'] === EnsembleType::Other->value ? $validated['type_other'] : null,
                'contact_membership_id' => filled($validated['contact_membership_id']) ? (int) $validated['contact_membership_id'] : null,
                'email' => filled($validated['email']) ? $validated['email'] : null,
                'timezone' => $validated['timezone'],
                'rehearsal_address' => filled($validated['rehearsal_address']) ? $validated['rehearsal_address'] : null,
            ]);

            if ($newLogo !== null) {
                $this->ensemble->logo_path = $newLogo;
            }

            $changes = $this->ensemble->getDirty();
            $before = array_intersect_key($this->ensemble->getRawOriginal(), $changes);

            $this->ensemble->save();

            if ($changes !== []) {
                activity('ensembles')
                    ->performedOn($this->ensemble)
                    ->causedBy(Auth::user())
                    ->event('updated')
                    ->withProperties(['old' => $before, 'attributes' => $this->ensemble->only(array_keys($changes))])
                    ->log('Changed the ensemble settings');
            }
        });

        if ($newLogo !== null && $oldLogo !== null) {
            Storage::disk('public')->delete($oldLogo);
        }

        $this->logo = null;
        $this->ensemble->refresh();
        $this->fillFromEnsemble();

        Flux::toast(variant: 'success', text: __('Saved.'));
    }

    /**
     * Take the logo away.
     */
    public function removeLogo(): void
    {
        Gate::authorize('updateSettings', $this->ensemble);

        $oldLogo = $this->ensemble->logo_path;

        if ($oldLogo === null) {
            return;
        }

        $this->ensemble->update(['logo_path' => null]);

        activity('ensembles')
            ->performedOn($this->ensemble)
            ->causedBy(Auth::user())
            ->event('updated')
            ->withProperties(['old' => ['logo_path' => $oldLogo], 'attributes' => ['logo_path' => null]])
            ->log('Removed the ensemble logo');

        Storage::disk('public')->delete($oldLogo);

        Flux::toast(variant: 'success', text: __('Logo removed.'));
    }

    /**
     * Everyone in the ensemble, A to Z, for picking the contact person.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function members(): Collection
    {
        return $this->ensemble->users()->orderBy('first_name')->orderBy('last_name')->get();
    }

    #[Computed]
    public function contactPerson(): ?User
    {
        return $this->ensemble->contactPerson();
    }

    #[Computed]
    public function canEdit(): bool
    {
        return Gate::allows('updateSettings', $this->ensemble);
    }

    private function fillFromEnsemble(): void
    {
        $picked = $this->ensemble->contactMembership;

        $this->name = $this->ensemble->name;
        $this->short_name = $this->ensemble->short_name ?? '';
        $this->type = $this->ensemble->type->value;
        $this->type_other = $this->ensemble->type_other ?? '';
        $this->contact_membership_id = $picked !== null && (int) $picked->ensemble_id === (int) $this->ensemble->id ? (string) $picked->id : '';
        $this->email = $this->ensemble->email ?? '';
        $this->timezone = $this->ensemble->timezone;
        $this->rehearsal_address = $this->ensemble->rehearsal_address ?? '';
    }
}; ?>

<section class="w-full">
    @if ($ensemble)
        <x-pages::ensemble.layout :ensemble="$ensemble" tab="settings" :heading="__('Settings')">
            @if ($this->canEdit)
                <form wire:submit="save" class="flex flex-col gap-6" data-test="settings-form">
                    <flux:input wire:model="name" :label="__(':Ensemble name', ['ensemble' => $ensemble->word()])" type="text" required />

                    <flux:input
                        wire:model="short_name"
                        :label="__('Short name')"
                        :description="__('Up to 8 letters. It shows in the menu bar and in lists.')"
                        type="text"
                        maxlength="8"
                        required
                    />

                    <flux:select wire:model.live="type" :label="__('What kind of ensemble is it?')" required>
                        @foreach (\App\Enums\EnsembleType::cases() as $option)
                            <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    @if ($type === \App\Enums\EnsembleType::Other->value)
                        <flux:input
                            wire:model="type_other"
                            :label="__('Tell us what kind')"
                            type="text"
                            required
                            :placeholder="__('For example, Ukulele Group')"
                            data-test="type-other"
                        />
                    @endif

                    <div class="flex flex-col gap-3" data-test="logo-field">
                        <flux:label>{{ __('Logo') }}</flux:label>
                        <div class="flex items-center gap-4">
                            @if ($logo && $logo->isPreviewable() && ! $errors->has('logo'))
                                <img src="{{ $logo->temporaryUrl() }}" alt="" class="size-16 rounded-xl object-contain" />
                            @elseif ($ensemble->logo_path)
                                <img src="{{ $ensemble->logoUrl() }}" alt="{{ __('Current logo') }}" class="size-16 rounded-xl object-contain" data-test="current-logo" />
                            @else
                                <div class="flex size-16 items-center justify-center rounded-xl bg-zinc-100 text-zinc-400 dark:bg-zinc-700">
                                    <flux:icon name="photo" />
                                </div>
                            @endif

                            <div class="flex flex-col gap-1">
                                <input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" class="text-sm" data-test="logo-input" />
                                <flux:text class="text-xs">{{ __('Optional. A PNG, JPG or WebP picture, up to 2 MB. Square works best.') }}</flux:text>
                            </div>
                        </div>
                        <flux:error name="logo" />

                        @if ($ensemble->logo_path)
                            <div>
                                <flux:button
                                    variant="ghost"
                                    size="sm"
                                    wire:click="removeLogo"
                                    wire:confirm="{{ __('Remove the logo?') }}"
                                    data-test="remove-logo-button"
                                >
                                    {{ __('Remove logo') }}
                                </flux:button>
                            </div>
                        @endif
                    </div>

                    <flux:select
                        wire:model="contact_membership_id"
                        :label="__('Contact person')"
                        :description="__('If nobody is picked, or they leave, the admin who has been here longest is the contact.')"
                    >
                        <flux:select.option value="">{{ __('Nobody picked') }}</flux:select.option>
                        @foreach ($this->members as $member)
                            <flux:select.option :value="(string) $member->membership->id">{{ $member->name }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:input wire:model="email" :label="__(':Ensemble email', ['ensemble' => $ensemble->word()])" :description="__('Optional.')" type="email" />

                    <flux:select wire:model="timezone" :label="__('Time zone')">
                        @foreach (timezone_identifiers_list() as $zone)
                            <flux:select.option :value="$zone">{{ str_replace(['/', '_'], [' / ', ' '], $zone) }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:textarea
                        wire:model="rehearsal_address"
                        :label="__('Rehearsal address')"
                        :description="__('Optional. Where you usually rehearse.')"
                        rows="3"
                    />

                    <div>
                        <flux:button type="submit" variant="primary" class="w-full" data-test="save-settings-button">
                            {{ __('Save') }}
                        </flux:button>
                    </div>
                </form>
            @else
                <div class="mb-6 flex items-start gap-3 rounded-2xl bg-accent/10 px-5 py-4 text-sm text-zinc-700 dark:text-zinc-200" data-test="admins-only-note">
                    <flux:icon name="information-circle" variant="mini" class="mt-0.5 size-5 shrink-0 text-accent-content" />
                    <div>
                        <p>{{ __('Only admins can change these. Ask one of your admins if something needs updating.') }}</p>
                        <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400" data-test="admin-names">
                            {{ __('Admins:') }} {{ $ensemble->users()->wherePivot('role', \App\Enums\Role::Admin->value)->orderBy('first_name')->orderBy('last_name')->get()->pluck('name')->join(', ') }}
                        </p>
                    </div>
                </div>

                @if ($ensemble->logo_path)
                    <img src="{{ $ensemble->logoUrl() }}" alt="{{ __('Logo') }}" class="mb-4 size-16 rounded-xl object-contain" data-test="current-logo" />
                @endif

                <dl class="divide-y divide-zinc-200/70 dark:divide-zinc-700" data-test="settings-list">
                    @php
                        $rows = [
                            __(':Ensemble name', ['ensemble' => $ensemble->word()]) => $ensemble->name,
                            __('Short name') => $ensemble->short_name,
                            __('Kind of ensemble') => $ensemble->type === \App\Enums\EnsembleType::Other ? $ensemble->type_other : $ensemble->type->label(),
                            __('Contact person') => $this->contactPerson?->name,
                            __(':Ensemble email', ['ensemble' => $ensemble->word()]) => $ensemble->email,
                            __('Time zone') => str_replace(['/', '_'], [' / ', ' '], $ensemble->timezone),
                            __('Rehearsal address') => $ensemble->rehearsal_address,
                        ];
                    @endphp

                    @foreach ($rows as $label => $value)
                        <div class="grid gap-1 py-3 sm:grid-cols-3 sm:gap-4">
                            <dt class="text-sm font-medium text-zinc-500 dark:text-white/70">{{ $label }}</dt>
                            <dd class="text-sm whitespace-pre-line text-zinc-800 sm:col-span-2 dark:text-zinc-100">{{ filled($value) ? $value : __('Not set yet') }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </x-pages::ensemble.layout>
    @endif
</section>
