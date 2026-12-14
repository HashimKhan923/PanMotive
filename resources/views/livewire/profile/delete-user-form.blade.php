<?php

use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component
{
    public string $password = '';

    /**
     * Delete the currently authenticated user.
     */
    public function deleteUser(Logout $logout): void
    {
        $this->validate([
            'password' => ['required', 'string', 'current_password'],
        ]);

        // Same rule as the app and the phone site: only shopper accounts close themselves. A store or
        // staff account has payouts, orders and records tied to it, so support closes those.
        if (self::runsStoreOrStaff()) {
            $this->addError('password', 'This account also runs a store or staff access. Please contact support to close it.');

            return;
        }

        $user = Auth::user();
        $user->tokens()->delete();
        \App\Models\AppPushToken::where('user_id', $user->id)->delete();
        tap($user, $logout(...))->delete();

        $this->redirect('/', navigate: true);
    }

    public static function runsStoreOrStaff(): bool
    {
        $user = Auth::user();

        return $user->hasAnyRole(\App\Services\Auth\SocialAccountService::STAFF) || $user->sellerProfile !== null;
    }
}; ?>

<section class="space-y-6">
    <header>
        <h2 class="text-lg font-medium text-fg">
            {{ __('Delete Account') }}
        </h2>

        <p class="mt-1 text-sm text-muted">
            {{ __('Once your account is deleted, all of its resources and data will be permanently deleted. Before deleting your account, please download any data or information that you wish to retain.') }}
        </p>
    </header>

    @if ($this->runsStoreOrStaff())
        <p class="rounded-lg bg-surface-2 px-4 py-3 text-sm text-muted">This account also runs a store or has staff access, so it can't be deleted here. Please contact <a href="mailto:support@panmotive.com" class="font-semibold text-fg underline">support@panmotive.com</a> to close it.</p>
    @else
    <x-danger-button
        x-data=""
        x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')"
    >{{ __('Delete Account') }}</x-danger-button>
    @endif

    <x-modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable>
        <form wire:submit="deleteUser" class="p-6">

            <h2 class="text-lg font-medium text-fg">
                {{ __('Are you sure you want to delete your account?') }}
            </h2>

            <p class="mt-1 text-sm text-muted">
                {{ __('Once your account is deleted, all of its resources and data will be permanently deleted. Please enter your password to confirm you would like to permanently delete your account.') }}
            </p>

            <div class="mt-6">
                <x-input-label for="password" value="{{ __('Password') }}" class="sr-only" />

                <x-text-input
                    wire:model="password"
                    id="password"
                    name="password"
                    type="password"
                    class="mt-1 block w-3/4"
                    placeholder="{{ __('Password') }}"
                />

                <x-input-error :messages="$errors->get('password')" class="mt-2" />
            </div>

            <div class="mt-6 flex justify-end">
                <x-secondary-button x-on:click="$dispatch('close')">
                    {{ __('Cancel') }}
                </x-secondary-button>

                <x-danger-button class="ms-3">
                    {{ __('Delete Account') }}
                </x-danger-button>
            </div>
        </form>
    </x-modal>
</section>
