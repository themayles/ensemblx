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

    /**
     * The Musical Director choice for someone who isn't in ensemblx.
     */
    private const OUTSIDE = 'outside';

    public ?Ensemble $ensemble = null;

    public string $name = '';
    public string $short_name = '';
    public string $type = '';
    public string $type_other = '';
    public string $contact_membership_id = '';
    public string $musical_director = '';
    public string $musical_director_name = '';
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
            'musical_director' => ['nullable', Rule::when($this->musical_director !== self::OUTSIDE, [Rule::exists('ensemble_user', 'id')->where('ensemble_id', $this->ensemble->id)])],
            'musical_director_name' => ['nullable', 'required_if:musical_director,'.self::OUTSIDE, 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'timezone' => ['required', 'timezone:all'],
            'rehearsal_address' => ['nullable', 'string', 'max:1000'],
            'logo' => $this->logoRules(),
        ], $this->logoMessages(), [
            'short_name' => __('short name'),
            'type' => __('type of ensemble'),
            'type_other' => __('kind of ensemble'),
            'contact_membership_id' => __('contact person'),
            'musical_director' => __('Musical Director'),
            'musical_director_name' => __('Musical Director\'s name'),
            'timezone' => __('time zone'),
            'rehearsal_address' => __('rehearsal address'),
            'logo' => __('logo'),
        ]);

        $oldLogo = $this->ensemble->logo_path;
        $newLogo = ($validated['logo'] ?? null) !== null ? $validated['logo']->store('logos', 'public') : null;

        $outside = $validated['musical_director'] === self::OUTSIDE;

        DB::transaction(function () use ($validated, $newLogo, $outside) {
            $this->ensemble->fill([
                'name' => $validated['name'],
                'short_name' => $validated['short_name'],
                'type' => $validated['type'],
                'type_other' => $validated['type'] === EnsembleType::Other->value ? $validated['type_other'] : null,
                'contact_membership_id' => filled($validated['contact_membership_id']) ? (int) $validated['contact_membership_id'] : null,
                'musical_director_membership_id' => ! $outside && filled($validated['musical_director']) ? (int) $validated['musical_director'] : null,
                'musical_director_name' => $outside ? trim($validated['musical_director_name']) : null,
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
     * Check a logo as soon as it arrives, so a problem shows straight away.
     */
    public function updatedLogo(): void
    {
        $this->validateOnly('logo', ['logo' => $this->logoRules()], $this->logoMessages());
    }

    /**
     * @return list<string>
     */
    private function logoRules(): array
    {
        return ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];
    }

    /**
     * @return array<string, string>
     */
    private function logoMessages(): array
    {
        return [
            'logo.max' => __('That logo is too big. Please pick one under 2 MB.'),
            'logo.image' => __('That file isn\'t a picture. Please pick a PNG, JPG or WebP logo.'),
            'logo.mimes' => __('That kind of picture won\'t work. Please pick a PNG, JPG or WebP logo.'),
            'logo.uploaded' => __('That logo didn\'t upload. Please try again, or pick a smaller one.'),
        ];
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
        $director = $this->ensemble->musicalDirectorMembership;
        $this->musical_director = match (true) {
            $director !== null && (int) $director->ensemble_id === (int) $this->ensemble->id => (string) $director->id,
            filled($this->ensemble->musical_director_name) => self::OUTSIDE,
            default => '',
        };
        $this->musical_director_name = $this->musical_director === self::OUTSIDE ? $this->ensemble->musical_director_name : '';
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

                    <div
                        class="flex flex-col gap-3"
                        data-test="logo-field"
                        x-data="{
                            uploading: false,
                            progress: 0,
                            problem: '',
                            pick(event) {
                                const file = event.target.files[0];
                                event.target.value = '';
                                this.problem = '';

                                if (! file) return;

                                if (! ['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) {
                                    this.problem = {{ Js::from(__('That kind of picture won\'t work. Please pick a PNG, JPG or WebP logo.')) }};
                                    return;
                                }

                                if (file.size > 2 * 1024 * 1024) {
                                    this.problem = {{ Js::from(__('That logo is :size MB, which is too big. Please pick one under 2 MB.')) }}.replace(':size', (file.size / 1048576).toFixed(1));
                                    return;
                                }

                                this.uploading = true;
                                this.progress = 0;

                                $wire.upload(
                                    'logo',
                                    file,
                                    () => { this.uploading = false },
                                    () => {
                                        this.uploading = false;
                                        this.problem = {{ Js::from(__('That logo didn\'t upload. Please try again, or pick a smaller one.')) }};
                                    },
                                    (e) => { this.progress = e.detail.progress },
                                );
                            },
                        }"
                    >
                        <flux:label>{{ __('Logo') }}</flux:label>
                        <div class="flex items-center gap-4">
                            @if ($logo && $logo->isPreviewable() && ! $errors->has('logo'))
                                <img src="{{ $logo->temporaryUrl() }}" alt="" class="size-16 rounded-xl object-contain" data-test="new-logo" />
                            @elseif ($ensemble->logo_path)
                                <img src="{{ $ensemble->logoUrl() }}" alt="{{ __('Current logo') }}" class="size-16 rounded-xl object-contain" data-test="current-logo" />
                            @else
                                <div class="flex size-16 items-center justify-center rounded-xl bg-zinc-100 text-zinc-400 dark:bg-zinc-700">
                                    <flux:icon name="photo" />
                                </div>
                            @endif

                            <div class="flex flex-col items-start gap-2">
                                <input type="file" x-ref="logoInput" x-on:change="pick($event)" accept="image/png,image/jpeg,image/webp" class="hidden" data-test="logo-input" />

                                <div class="flex flex-wrap items-center gap-2">
                                    <flux:button type="button" icon="photo" x-on:click="$refs.logoInput.click()" x-bind:disabled="uploading" data-test="choose-logo-button">
                                        {{ $ensemble->logo_path || $logo ? __('Change logo') : __('Upload a logo') }}
                                    </flux:button>

                                    @if ($ensemble->logo_path)
                                        <flux:button
                                            variant="ghost"
                                            size="sm"
                                            wire:click="removeLogo"
                                            wire:confirm="{{ __('Remove the logo?') }}"
                                            data-test="remove-logo-button"
                                        >
                                            {{ __('Remove logo') }}
                                        </flux:button>
                                    @endif
                                </div>

                                <flux:text class="text-xs" x-show="uploading" x-cloak>{{ __('Uploading…') }} <span x-text="progress + '%'"></span></flux:text>
                                <flux:text class="text-xs" x-show="! uploading">{{ __('Optional. A PNG, JPG or WebP picture, up to 2 MB. Square works best.') }}</flux:text>
                                @if ($logo && ! $errors->has('logo'))
                                    <flux:text class="text-xs" data-test="logo-ready">{{ __('Looking good. Press Save to keep it.') }}</flux:text>
                                @endif
                            </div>
                        </div>

                        <p class="text-sm font-medium text-red-600 dark:text-red-400" x-show="problem" x-text="problem" x-cloak role="alert" data-test="logo-problem"></p>
                        <flux:error name="logo" />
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

                    <flux:select
                        wire:model.live="musical_director"
                        :label="__('Musical Director')"
                        :description="__('Optional. Pick someone from the list, or type a name if they aren\'t on ensemblx.')"
                        data-test="musical-director-select"
                    >
                        <flux:select.option value="">{{ __('Nobody picked') }}</flux:select.option>
                        @foreach ($this->members as $member)
                            <flux:select.option :value="(string) $member->membership->id">{{ $member->name }}</flux:select.option>
                        @endforeach
                        <flux:select.option value="outside">{{ __('Someone not on ensemblx') }}</flux:select.option>
                    </flux:select>

                    @if ($musical_director === 'outside')
                        <flux:input
                            wire:model="musical_director_name"
                            :label="__('Their name')"
                            type="text"
                            required
                            :placeholder="__('For example, Pat Smith')"
                            data-test="musical-director-name"
                        />
                    @endif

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
                            __('Musical Director') => $ensemble->musicalDirectorName(),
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
