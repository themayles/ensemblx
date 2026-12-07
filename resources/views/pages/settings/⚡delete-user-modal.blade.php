<?php

use App\Actions\Users\DeleteUser;
use App\Concerns\PasswordValidationRules;
use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    use PasswordValidationRules;

    public string $password = '';

    /**
     * Names of the ensembles that will be deleted with the account.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function ensemblesToBeDeleted(): array
    {
        $user = Auth::user();

        if ($user === null) {
            return [];
        }

        return app(DeleteUser::class)
            ->ensemblesToBeDeleted($user)
            ->pluck('name')
            ->all();
    }

    /**
     * Delete the currently authenticated user.
     */
    public function deleteUser(Logout $logout, DeleteUser $deleteUser): void
    {
        $this->validate([
            'password' => $this->currentPasswordRules(),
        ]);

        $user = Auth::user();

        $logout();

        $deleteUser->delete($user);

        $this->redirect('/', navigate: true);
    }
}; ?>

<flux:modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable class="max-w-lg">
    <form method="POST" wire:submit="deleteUser" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('Are you sure you want to delete your account?') }}</flux:heading>

            <flux:subheading>
                {{ __('Once your account is deleted, all of its resources and data will be permanently deleted. Please enter your password to confirm you would like to permanently delete your account.') }}
            </flux:subheading>
        </div>

        <flux:input wire:model="password" :label="__('Password')" type="password" viewable />

        @if ($this->ensemblesToBeDeleted)
            <flux:callout variant="danger" icon="exclamation-triangle" data-test="ensembles-to-be-deleted">
                <flux:callout.heading>{{ __('These ensembles will also be permanently deleted') }}</flux:callout.heading>
                <flux:callout.text>
                    {{ __('You are their only admin and no member is left to take over.') }}
                    <ul class="mt-2 list-disc ps-5">
                        @foreach ($this->ensemblesToBeDeleted as $ensembleName)
                            <li>{{ $ensembleName }}</li>
                        @endforeach
                    </ul>
                </flux:callout.text>
            </flux:callout>
        @endif

        <div class="flex justify-end space-x-2 rtl:space-x-reverse">
            <flux:modal.close>
                <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>

            <flux:button variant="danger" type="submit" data-test="confirm-delete-user-button">
                {{ __('Delete account') }}
            </flux:button>
        </div>
    </form>
</flux:modal>
