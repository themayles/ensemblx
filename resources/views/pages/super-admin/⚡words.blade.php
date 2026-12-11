<?php

use App\Enums\EnsembleType;
use App\Models\EnsembleTypeWord;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.super-admin'), Title('Words')] class extends Component {
    /**
     * The word for each type of ensemble, keyed by the type's value.
     *
     * @var array<string, string>
     */
    public array $words = [];

    public function mount(): void
    {
        Gate::authorize('super-admin');

        foreach ($this->editableTypes() as $type) {
            $this->words[$type->value] = $type->word();
        }
    }

    /**
     * Save the words. Each is one word or a few, in lower case.
     */
    public function save(): void
    {
        Gate::authorize('super-admin');

        $rules = [];
        $attributes = [];

        foreach ($this->editableTypes() as $type) {
            $rules['words.'.$type->value] = ['required', 'string', 'max:30', 'regex:/^[\pL\s\-]+$/u'];
            $attributes['words.'.$type->value] = __('word for :type', ['type' => $type->label()]);
        }

        $this->validate($rules, ['regex' => __('The :attribute can only have letters, spaces and dashes.')], $attributes);

        $old = [];
        $new = [];

        DB::transaction(function () use (&$old, &$new) {
            foreach ($this->editableTypes() as $type) {
                $word = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $this->words[$type->value]) ?? ''));
                $current = $type->word();

                if ($word === $current) {
                    continue;
                }

                EnsembleTypeWord::query()->updateOrCreate(['type' => $type->value], ['word' => $word]);
                $old[$type->value] = $current;
                $new[$type->value] = $word;
            }

            if ($new !== []) {
                activity('super-admin')
                    ->causedBy(Auth::user())
                    ->event('updated')
                    ->withProperties(['old' => $old, 'attributes' => $new])
                    ->log('Changed the ensemble words');
            }
        });

        $this->mount();

        Flux::toast(variant: 'success', text: __('Saved.'));
    }

    /**
     * Every type except Other, which always says "ensemble".
     *
     * @return list<EnsembleType>
     */
    public function editableTypes(): array
    {
        return array_values(array_filter(EnsembleType::cases(), fn (EnsembleType $type) => $type->hasEditableWord()));
    }
}; ?>

<section>
    <h1 class="mb-2 text-base font-bold">{{ __('Words') }}</h1>
    <p class="mb-6 text-zinc-500">{{ __('The word the app uses for each type of ensemble, for example "Everything about your band, in one place." Screens that are not about one ensemble, and the Other type, always say "ensemble".') }}</p>

    <form wire:submit="save" data-test="words-form">
        <table class="w-full max-w-xl border-collapse text-left">
            <thead>
                <tr class="border-b border-zinc-300 dark:border-zinc-700">
                    <th class="py-2 pr-4 font-bold">{{ __('Type') }}</th>
                    <th class="py-2 font-bold">{{ __('Word') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($this->editableTypes() as $type)
                    <tr class="border-b border-zinc-200 dark:border-zinc-800" data-test="word-row">
                        <td class="py-2 pr-4"><label for="word-{{ $type->value }}">{{ $type->label() }}</label></td>
                        <td class="py-2">
                            <input
                                id="word-{{ $type->value }}"
                                type="text"
                                wire:model="words.{{ $type->value }}"
                                maxlength="30"
                                class="w-full border border-zinc-300 bg-transparent px-2 py-1 dark:border-zinc-700"
                            />
                            @error('words.'.$type->value)
                                <p class="mt-1 text-red-600">{{ $message }}</p>
                            @enderror
                        </td>
                    </tr>
                @endforeach
                <tr class="border-b border-zinc-200 dark:border-zinc-800">
                    <td class="py-2 pr-4">{{ EnsembleType::Other->label() }}</td>
                    <td class="py-2 text-zinc-500">ensemble {{ __('(always)') }}</td>
                </tr>
            </tbody>
        </table>

        <button type="submit" class="mt-6 cursor-pointer border border-zinc-900 px-4 py-1 font-bold hover:bg-zinc-900 hover:text-white dark:border-zinc-100 dark:hover:bg-zinc-100 dark:hover:text-zinc-900" data-test="save-words">{{ __('Save') }}</button>
    </form>
</section>
