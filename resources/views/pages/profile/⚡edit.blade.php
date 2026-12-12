<?php

use App\Actions\Profiles\UpdateBirthday;
use App\Actions\Profiles\UpdateProfile;
use App\Enums\Instrument;
use App\Models\Ensemble;
use App\Models\Membership;
use App\Support\Birthdays;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Title('Edit my profile')] class extends Component {
    use WithFileUploads;

    public ?Ensemble $ensemble = null;

    public ?Membership $membership = null;

    public string $phone = '';
    public string $town = '';
    public string $fun_fact = '';
    public bool $everywhere = false;

    public string $birthday_day = '';
    public string $birthday_month = '';
    public bool $hide_birthday = false;
    public bool $hide_star_sign = false;

    /** @var list<string> */
    public array $instruments = [];
    public string $primary_instrument = '';
    public string $instrument_other = '';

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    /**
     * Your profile in the ensemble you are looking at right now.
     */
    public function mount(): void
    {
        $user = Auth::user();
        $ensemble = $user->currentEnsemble();

        if ($ensemble === null) {
            $this->redirectRoute('dashboard');

            return;
        }

        $this->ensemble = $ensemble;
        $this->membership = $user->membershipOf($ensemble);
        $this->phone = $this->membership->phone ?? '';
        $this->town = $this->membership->town ?? '';
        $this->fun_fact = $this->membership->fun_fact ?? '';
        $this->instruments = array_map(fn (Instrument $i) => $i->value, $this->membership->instrumentList());
        $this->primary_instrument = $this->membership->primary_instrument?->value ?? '';
        $this->instrument_other = $this->membership->instrument_other ?? '';
        $this->birthday_day = (string) ($user->birthday_day ?? '');
        $this->birthday_month = (string) ($user->birthday_month ?? '');
        $this->hide_birthday = (bool) $user->hide_birthday;
        $this->hide_star_sign = (bool) $user->hide_star_sign;
    }

    public function save(UpdateProfile $updater, UpdateBirthday $birthdays): void
    {
        $validated = $this->validate([
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\s.\-]+$/', function (string $attribute, mixed $value, \Closure $fail) {
                if (preg_match_all('/[0-9]/', (string) $value) < 6) {
                    $fail(__('That doesn\'t look like a phone number.'));
                }
            }],
            'town' => ['nullable', 'string', 'max:100'],
            'fun_fact' => ['nullable', 'string', 'max:280'],
            'everywhere' => ['boolean'],
            'photo' => $this->photoRules(),
            'instruments' => ['array'],
            'instruments.*' => [Rule::enum(Instrument::class)],
            'primary_instrument' => ['nullable', Rule::enum(Instrument::class)],
            'instrument_other' => [Rule::requiredIf(in_array(Instrument::Other->value, $this->instruments, true)), 'nullable', 'string', 'max:50'],
            'birthday_day' => ['nullable', 'required_with:birthday_month', 'integer', 'between:1,31'],
            'birthday_month' => ['nullable', 'required_with:birthday_day', 'integer', 'between:1,12', function (string $attribute, mixed $value, \Closure $fail) {
                if (filled($value) && filled($this->birthday_day) && is_numeric($value) && is_numeric($this->birthday_day)
                    && ! Birthdays::isValid((int) $this->birthday_day, (int) $value)) {
                    $fail(__('That month doesn\'t have that many days.'));
                }
            }],
            'hide_birthday' => ['boolean'],
            'hide_star_sign' => ['boolean'],
        ], [
            'birthday_day.required_with' => __('Pick the day too, or leave both empty.'),
            'birthday_month.required_with' => __('Pick the month too, or leave both empty.'),
            'phone.regex' => __('That doesn\'t look like a phone number.'),
            ...$this->photoMessages(),
        ], [
            'fun_fact' => __('fun fact'),
            'instruments.*' => __('instrument'),
            'primary_instrument' => __('main instrument'),
            'instrument_other' => __('other instrument'),
            'photo' => __('photo'),
            'birthday_day' => __('day'),
            'birthday_month' => __('month'),
        ]);

        $everywhere = $this->everywhere && $this->hasOtherEnsembles;

        $birthdays->update(
            Auth::user(),
            filled($validated['birthday_day'] ?? null) ? (int) $validated['birthday_day'] : null,
            filled($validated['birthday_month'] ?? null) ? (int) $validated['birthday_month'] : null,
        );
        $birthdays->updatePrivacy(Auth::user(), (bool) $validated['hide_birthday'], (bool) $validated['hide_star_sign']);

        $updater->update(Auth::user(), $this->membership, [
            'phone' => $validated['phone'],
            'town' => $validated['town'],
            'fun_fact' => $validated['fun_fact'],
        ], $everywhere,
            instruments: array_map(fn (string $value) => Instrument::from($value), $validated['instruments'] ?? []),
            primary: filled($validated['primary_instrument'] ?? null) ? Instrument::from($validated['primary_instrument']) : null,
            instrumentOther: $validated['instrument_other'] ?? null,
            photo: $validated['photo'] ?? null,
        );

        Flux::toast(variant: 'success', text: $everywhere ? __('Saved to all your profiles.') : __('Saved.'));

        $this->redirectRoute('ensemble.members.show', $this->membership, navigate: true);
    }

    /**
     * Check a photo as soon as it arrives, so a problem shows straight away.
     */
    public function updatedPhoto(): void
    {
        $this->validateOnly('photo', ['photo' => $this->photoRules()], $this->photoMessages());
    }

    /**
     * @return list<string>
     */
    private function photoRules(): array
    {
        return ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'];
    }

    /**
     * @return array<string, string>
     */
    private function photoMessages(): array
    {
        return [
            'photo.max' => __('That photo is too big. Please pick one under 8 MB.'),
            'photo.image' => __('That file isn\'t a picture. Please pick a PNG, JPG or WebP photo.'),
            'photo.mimes' => __('That kind of picture won\'t work. Please pick a PNG, JPG or WebP photo.'),
            'photo.uploaded' => __('That photo didn\'t upload. Please try again, or pick a smaller one.'),
        ];
    }

    /**
     * Take the photo off this profile. Other profiles keep theirs.
     */
    public function removePhoto(): void
    {
        $old = $this->membership->photo_path;

        if ($old === null) {
            return;
        }

        $this->membership->update(['photo_path' => null]);

        activity('profiles')
            ->performedOn($this->membership)
            ->causedBy(Auth::user())
            ->event('updated')
            ->withProperties([
                'ensemble_id' => $this->membership->ensemble_id,
                'old' => ['photo_path' => $old],
                'attributes' => ['photo_path' => null],
            ])
            ->log('Removed their profile photo');

        Membership::forgetPhotos([$old]);

        Flux::toast(variant: 'success', text: __('Photo removed.'));
    }

    /**
     * The copy to all box only makes sense for someone in more than one ensemble.
     */
    #[Computed]
    public function hasOtherEnsembles(): bool
    {
        return Membership::where('user_id', Auth::id())->count() > 1;
    }
}; ?>

<section class="w-full">
    @if ($ensemble && $membership)
        <x-pages::ensemble.layout
            :ensemble="$ensemble"
            tab="members"
            :heading="__('Edit your :ensemble profile', ['ensemble' => $ensemble->word()])"
        >
            <flux:text class="-mt-3 mb-6 text-sm" data-test="profile-note">
                {{ __('This is how other members of :name will see you.', ['name' => $ensemble->name]) }}
                @if ($this->hasOtherEnsembles)
                    {{ __('Your profile in any other :ensemble can be different.', ['ensemble' => $ensemble->word()]) }}
                @endif
            </flux:text>

            <form wire:submit="save" class="flex flex-col gap-6" data-test="profile-form">
                <div
                    class="flex flex-col gap-3"
                    data-test="photo-field"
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
                                this.problem = {{ Js::from(__('That kind of picture won\'t work. Please pick a PNG, JPG or WebP photo.')) }};
                                return;
                            }

                            if (file.size > 8 * 1024 * 1024) {
                                this.problem = {{ Js::from(__('That photo is :size MB, which is too big. Please pick one under 8 MB.')) }}.replace(':size', (file.size / 1048576).toFixed(1));
                                return;
                            }

                            this.uploading = true;
                            this.progress = 0;

                            $wire.upload(
                                'photo',
                                file,
                                () => { this.uploading = false },
                                () => {
                                    this.uploading = false;
                                    this.problem = {{ Js::from(__('That photo didn\'t upload. Please try again, or pick a smaller one. If it keeps happening, let your admin know.')) }};
                                },
                                (e) => { this.progress = e.detail.progress },
                            );
                        },
                    }"
                >
                    <flux:label>{{ __('Photo') }}</flux:label>
                    <div class="flex items-center gap-4">
                        @if ($photo && $photo->isPreviewable() && ! $errors->has('photo'))
                            <img src="{{ $photo->temporaryUrl() }}" alt="" class="size-20 rounded-full object-cover" data-test="new-photo" />
                        @elseif ($membership->photo_path)
                            <img src="{{ $membership->photoUrl() }}" alt="{{ __('Your photo') }}" class="size-20 rounded-full object-cover" data-test="current-photo" />
                        @else
                            <div class="flex size-20 items-center justify-center rounded-full bg-accent/15 text-xl font-bold text-accent-content">
                                {{ $membership->user->initials() }}
                            </div>
                        @endif

                        <div class="flex flex-col items-start gap-2">
                            <input type="file" x-ref="photoInput" x-on:change="pick($event)" accept="image/png,image/jpeg,image/webp" class="hidden" data-test="photo-input" />

                            <div class="flex flex-wrap items-center gap-2">
                                <flux:button type="button" icon="camera" x-on:click="$refs.photoInput.click()" x-bind:disabled="uploading" data-test="choose-photo-button">
                                    {{ $membership->photo_path || $photo ? __('Change photo') : __('Upload a photo') }}
                                </flux:button>

                                @if ($membership->photo_path)
                                    <flux:button variant="ghost" size="sm" wire:click="removePhoto" wire:confirm="{{ __('Remove your photo?') }}" data-test="remove-photo-button">
                                        {{ __('Remove photo') }}
                                    </flux:button>
                                @endif
                            </div>

                            <flux:text class="text-xs" x-show="uploading" x-cloak>{{ __('Uploading…') }} <span x-text="progress + '%'"></span></flux:text>
                            <flux:text class="text-xs" x-show="! uploading">{{ __('Optional. A PNG, JPG or WebP picture, up to 8 MB. A friendly face works best.') }}</flux:text>
                            @if ($photo && ! $errors->has('photo'))
                                <flux:text class="text-xs" data-test="photo-ready">{{ __('Looking good. Press Save to keep it.') }}</flux:text>
                            @endif
                        </div>
                    </div>

                    <p class="text-sm font-medium text-red-600 dark:text-red-400" x-show="problem" x-text="problem" x-cloak role="alert" data-test="photo-problem"></p>
                    <flux:error name="photo" />
                </div>

                <flux:input wire:model="phone" :label="__('Phone')" :description="__('Optional. Leave it empty if you would rather not share it.')" type="tel" maxlength="30" />

                <div class="flex flex-col gap-3" data-test="birthday-field">
                    <flux:label>{{ __('Birthday') }}</flux:label>
                    <div class="grid grid-cols-2 gap-3 sm:max-w-sm">
                        <flux:select wire:model="birthday_day" :aria-label="__('Day')" data-test="birthday-day">
                            <flux:select.option value="">{{ __('Day') }}</flux:select.option>
                            @foreach (range(1, 31) as $day)
                                <flux:select.option :value="$day">{{ $day }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:select wire:model="birthday_month" :aria-label="__('Month')" data-test="birthday-month">
                            <flux:select.option value="">{{ __('Month') }}</flux:select.option>
                            @foreach (\App\Support\Birthdays::months() as $number => $name)
                                <flux:select.option :value="$number">{{ $name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                    <flux:text class="text-xs">
                        {{ __('Optional. Just the day and month, never the year. Your :ensemble will see it coming up on their home page.', ['ensemble' => $ensemble->word()]) }}
                        @if ($this->hasOtherEnsembles)
                            {{ __('It\'s the same in every :ensemble you belong to.', ['ensemble' => $ensemble->word()]) }}
                        @endif
                    </flux:text>
                    <flux:error name="birthday_day" />
                    <flux:error name="birthday_month" />

                    <div class="mt-1 flex flex-col gap-2" data-test="birthday-privacy">
                        <flux:checkbox wire:model="hide_birthday" :label="__('Hide my birthday')" data-test="hide-birthday" />
                        <flux:checkbox wire:model="hide_star_sign" :label="__('Hide my star sign')" data-test="hide-star-sign" />
                        <flux:text class="text-xs">{{ __('Your star sign comes from your birthday. Anything hidden is seen by you only.') }}</flux:text>
                    </div>
                </div>

                <flux:input wire:model="town" :label="__('Town')" :description="__('Optional.')" type="text" maxlength="100" />

                <flux:textarea
                    wire:model="fun_fact"
                    :label="__('Fun fact')"
                    :description="__('Optional. Something the others might not know about you. Up to 280 characters.')"
                    rows="2"
                    maxlength="280"
                />

                <flux:checkbox.group wire:model.live="instruments" :label="__('Instruments I play')" :description="__('Optional. Tick all you play here.')" data-test="instruments">
                    <div class="mt-1 grid grid-cols-1 gap-x-6 gap-y-2 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach (\App\Enums\Instrument::cases() as $option)
                            <flux:checkbox :value="$option->value" :label="$option->label()" />
                        @endforeach
                    </div>
                </flux:checkbox.group>

                @if (in_array(\App\Enums\Instrument::Other->value, $instruments, true))
                    <flux:input
                        wire:model="instrument_other"
                        :label="__('Tell us what other instrument')"
                        type="text"
                        maxlength="50"
                        required
                        :placeholder="__('For example, Bagpipes')"
                        data-test="instrument-other"
                    />
                @endif

                @if (count($instruments) > 1)
                    <flux:select wire:model="primary_instrument" :label="__('Main instrument')" :description="__('This one shows next to your name on the Members page.')" data-test="primary-instrument">
                        <flux:select.option value="">{{ __('Pick one') }}</flux:select.option>
                        @foreach (\App\Enums\Instrument::cases() as $option)
                            @if (in_array($option->value, $instruments, true))
                                <flux:select.option :value="$option->value">{{ $option === \App\Enums\Instrument::Other && filled($instrument_other) ? $instrument_other : $option->label() }}</flux:select.option>
                            @endif
                        @endforeach
                    </flux:select>
                @endif

                @if ($this->hasOtherEnsembles)
                    <flux:checkbox
                        wire:model="everywhere"
                        :label="__('For all ensemblx memberships')"
                        :description="__('Copies these details, photo included, to your profile everywhere you belong. You can still change each one later.')"
                        data-test="everywhere-checkbox"
                    />
                @endif

                <div class="flex flex-col gap-3 sm:flex-row-reverse sm:items-center">
                    <flux:button type="submit" variant="primary" class="w-full sm:w-auto" data-test="save-profile-button">
                        {{ __('Save') }}
                    </flux:button>
                    <flux:button variant="ghost" :href="route('ensemble.members.show', $membership)" wire:navigate>
                        {{ __('Cancel') }}
                    </flux:button>
                </div>
            </form>
        </x-pages::ensemble.layout>
    @endif
</section>
