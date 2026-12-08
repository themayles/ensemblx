<x-layouts::auth :title="__('Start your ensemble')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Start your ensemble')" :description="__('It only takes a minute.')" />

        <div class="rounded-2xl bg-amber-50 px-5 py-4 text-sm leading-relaxed text-amber-900 dark:bg-amber-900/30 dark:text-amber-100" data-test="new-ensemble-note">
            <p class="font-medium">{{ __('This sets up a brand new ensemble, with you looking after it.') }}</p>
            <p class="mt-1">{{ __('Want to join an ensemble that\'s already here? Ask its leaders to send you an invitation instead.') }}</p>
        </div>

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form
            method="POST"
            action="{{ route('register.store') }}"
            class="flex flex-col gap-6"
            x-data="{
                step: 1,
                type: @js(old('ensemble_type', '')),
                next() {
                    const fields = this.$refs.stepOne.querySelectorAll('input');

                    for (const field of fields) {
                        if (! field.reportValidity()) {
                            return;
                        }
                    }

                    this.step = 2;
                    this.$nextTick(() => this.$refs.ensembleName.querySelector('input')?.focus());
                },
            }"
            x-on:submit="if (step === 1) { $event.preventDefault(); next(); }"
        >
            @csrf

            <!-- Step 1: about you -->
            <div x-ref="stepOne" x-show="step === 1" class="flex flex-col gap-6" data-test="step-one">
                <flux:text class="text-sm font-medium uppercase tracking-wide">{{ __('Step 1 of 2: About you') }}</flux:text>

                <div class="grid gap-6 sm:grid-cols-2">
                    <flux:input
                        name="first_name"
                        :label="__('First name')"
                        :value="old('first_name')"
                        type="text"
                        required
                        autofocus
                        autocomplete="given-name"
                    />

                    <flux:input
                        name="last_name"
                        :label="__('Last name')"
                        :value="old('last_name')"
                        type="text"
                        required
                        autocomplete="family-name"
                    />
                </div>

                <flux:input
                    name="email"
                    :label="__('Email address')"
                    :value="old('email')"
                    type="email"
                    required
                    autocomplete="email"
                    placeholder="email@example.com"
                />

                <flux:input
                    name="password"
                    :label="__('Password')"
                    type="password"
                    required
                    autocomplete="new-password"
                    :placeholder="__('Password')"
                    passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                    viewable
                />

                <flux:input
                    name="password_confirmation"
                    :label="__('Type your password again')"
                    type="password"
                    required
                    autocomplete="new-password"
                    :placeholder="__('Password')"
                    passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                    viewable
                />

                <flux:button type="button" variant="primary" class="w-full" x-on:click="next()" data-test="next-step-button">
                    {{ __('Next: your ensemble') }}
                </flux:button>
            </div>

            <!-- Step 2: your ensemble -->
            <div x-show="step === 2" style="display: none" class="flex flex-col gap-6" data-test="step-two">
                <flux:text class="text-sm font-medium uppercase tracking-wide">{{ __('Step 2 of 2: Your ensemble') }}</flux:text>

                <div x-ref="ensembleName">
                    <flux:input
                        name="ensemble_name"
                        :label="__('Ensemble name')"
                        :value="old('ensemble_name')"
                        type="text"
                        required
                        autocomplete="organization"
                        :placeholder="__('For example, Ballarat Concert Band')"
                    />
                </div>

                <div x-on:change="type = $event.target.value">
                    <flux:select name="ensemble_type" :label="__('What kind of ensemble is it?')" :placeholder="__('Choose one')" required>
                        @foreach (\App\Enums\EnsembleType::cases() as $type)
                            <flux:select.option :value="$type->value" :selected="old('ensemble_type') === $type->value">{{ $type->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                <div x-show="type === 'other'" @if (old('ensemble_type') !== 'other') style="display: none" @endif data-test="type-other">
                    <flux:input
                        name="ensemble_type_other"
                        :label="__('Tell us what kind')"
                        :value="old('ensemble_type_other')"
                        type="text"
                        x-bind:required="type === 'other'"
                        :placeholder="__('For example, Ukulele Group')"
                    />
                </div>

                <flux:input
                    name="town"
                    :label="__('Town')"
                    :value="old('town')"
                    type="text"
                    required
                    :description="__('Where you usually rehearse. ensemblx is just for Victoria for now.')"
                    :placeholder="__('For example, Bendigo')"
                />

                <div class="flex flex-col gap-3">
                    <flux:button type="submit" variant="primary" class="w-full" data-test="register-user-button">
                        {{ __('Create my ensemble') }}
                    </flux:button>

                    <flux:button type="button" variant="ghost" class="w-full" x-on:click="step = 1" data-test="back-step-button">
                        {{ __('Back') }}
                    </flux:button>
                </div>
            </div>
        </form>

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-zinc-600 dark:text-zinc-400">
            <span>{{ __('Already have an account?') }}</span>
            <flux:link :href="route('login')" wire:navigate>{{ __('Log in') }}</flux:link>
        </div>
    </div>
</x-layouts::auth>
