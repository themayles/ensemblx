<?php

use App\Models\ProfilePhrase;
use App\Support\ProfileStory;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.super-admin'), Title('Phrases')] class extends Component {
    /**
     * Each sentence's wording, one way of saying it per line.
     *
     * @var array<string, string>
     */
    public array $phrases = [];

    public function mount(): void
    {
        Gate::authorize('super-admin');

        foreach (ProfileStory::phrases() as $key => $list) {
            $this->phrases[$key] = implode("\n", $list);
        }
    }

    public function save(): void
    {
        Gate::authorize('super-admin');

        $lists = [];

        foreach (ProfileStory::SENTENCES as $key => $sentence) {
            $lines = $this->lines($this->phrases[$key] ?? '');
            $lists[$key] = $lines;

            if ($lines === []) {
                $this->addError('phrases.'.$key, __('Give at least one way of saying it.'));

                continue;
            }

            if (count($lines) > 20) {
                $this->addError('phrases.'.$key, __('Twenty ways at most.'));
            }

            foreach ($lines as $number => $line) {
                if (mb_strlen($line) > 300) {
                    $this->addError('phrases.'.$key, __('Line :n is longer than 300 characters.', ['n' => $number + 1]));
                }

                foreach ($sentence['needs'] as $placeholder) {
                    if (! str_contains($line, $placeholder)) {
                        $this->addError('phrases.'.$key, __('Line :n needs :placeholder.', ['n' => $number + 1, 'placeholder' => $placeholder]));
                    }
                }
            }
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $current = ProfileStory::phrases();
        $old = [];
        $new = [];

        DB::transaction(function () use ($lists, $current, &$old, &$new) {
            foreach ($lists as $key => $lines) {
                if ($lines === $current[$key]) {
                    continue;
                }

                if ($lines === ProfileStory::PHRASES[$key]) {
                    ProfilePhrase::query()->where('key', $key)->delete();
                } else {
                    ProfilePhrase::query()->updateOrCreate(['key' => $key], ['phrases' => $lines]);
                }

                $old[$key] = $current[$key];
                $new[$key] = $lines;
            }

            if ($new !== []) {
                activity('super-admin')
                    ->causedBy(Auth::user())
                    ->event('updated')
                    ->withProperties(['old' => $old, 'attributes' => $new])
                    ->log('Changed the profile phrases');
            }
        });

        $this->mount();

        Flux::toast(variant: 'success', text: __('Saved.'));
    }

    /**
     * Put one sentence back to how the app started.
     */
    public function useDefaults(string $key): void
    {
        Gate::authorize('super-admin');

        abort_unless(isset(ProfileStory::PHRASES[$key]), 404);

        $this->phrases[$key] = implode("\n", ProfileStory::PHRASES[$key]);
        $this->resetErrorBag('phrases.'.$key);
    }

    /**
     * @return list<string>
     */
    private function lines(string $text): array
    {
        $lines = array_map(fn (string $line) => trim(preg_replace('/\s+/u', ' ', $line) ?? ''), preg_split('/\R/u', $text) ?: []);

        return array_values(array_filter($lines, fn (string $line) => $line !== ''));
    }
}; ?>

<section>
    <h1 class="mb-2 text-base font-bold">{{ __('Phrases') }}</h1>
    <p class="mb-2 text-zinc-500">{{ __('The sentences on member profiles. One way of saying it per line. Each member always gets the same line, picked from their profile, so changing the number of lines reshuffles who gets which.') }}</p>
    <p class="mb-6 text-zinc-500">{{ __('Placeholders: :name first name, :town town, :main main instrument, :others other instruments, :fact fun fact, :phone phone number, :birthday birthday (day and month), :sign star sign, :ensemble the ensemble word (band, choir...).') }}</p>

    <form wire:submit="save" class="max-w-3xl space-y-8" data-test="phrases-form">
        @foreach (\App\Support\ProfileStory::SENTENCES as $key => $sentence)
            <div data-test="phrase-{{ $key }}">
                <div class="mb-1 flex items-baseline justify-between gap-4">
                    <label for="phrases-{{ $key }}" class="font-bold">{{ __($sentence['label']) }}</label>
                    <button type="button" wire:click="useDefaults('{{ $key }}')" class="cursor-pointer text-zinc-500 hover:underline">{{ __('Use the defaults') }}</button>
                </div>
                <p class="mb-2 text-zinc-500">{{ __('Must include') }} {{ implode(', ', $sentence['needs']) }}@if ($sentence['may'] !== []) . {{ __('May include') }} {{ implode(', ', $sentence['may']) }}@endif</p>
                <textarea
                    id="phrases-{{ $key }}"
                    wire:model="phrases.{{ $key }}"
                    rows="5"
                    class="w-full border border-zinc-300 bg-transparent px-2 py-1 leading-relaxed dark:border-zinc-700"
                ></textarea>
                @error('phrases.'.$key)
                    <p class="mt-1 text-red-600">{{ $message }}</p>
                @enderror
            </div>
        @endforeach

        <button type="submit" class="cursor-pointer border border-zinc-900 px-4 py-1 font-bold hover:bg-zinc-900 hover:text-white dark:border-zinc-100 dark:hover:bg-zinc-100 dark:hover:text-zinc-900" data-test="save-phrases">{{ __('Save') }}</button>
    </form>
</section>
