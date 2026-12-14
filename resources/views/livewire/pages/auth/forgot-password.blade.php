<?php

use Illuminate\Support\Facades\Password;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public string $email = '';

    /**
     * Send a password reset link to the provided email address.
     */
    public function sendPasswordResetLink(): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        // We will send the password reset link to this user. Once we have attempted
        // to send the link, we will examine the response then see the message we
        // need to show to the user. Finally, we'll send out a proper response.
        // Per-address throttling: a handful of tries per network address an hour.
        $key = 'forgot-password:'.request()->ip();
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, 6)) {
            $this->addError('email', 'Too many requests. Please try again in a little while.');

            return;
        }
        \Illuminate\Support\Facades\RateLimiter::hit($key, 3600);

        Password::sendResetLink($this->only('email'));

        // The same answer whether or not the email has an account, so this page can't be used to find
        // out who is registered.
        $this->reset('email');

        session()->flash('status', 'If that email has a Panmotive account, we have sent a link to reset the password. Check your inbox and spam folder.');
    }
}; ?>

<div>
    @if (\App\Support\Portal::current() === \App\Support\Portal::SHOP)
        <x-phone.auth title="Reset your password" sub="We'll email you a link to choose a new password.">
            @if (session('status'))<p class="pa-good pa-small-s mb-3" role="status">{{ session('status') }}</p>@endif
            <form wire:submit="sendPasswordResetLink" class="grid gap-3">
                <div>
                    <label class="pa-field {{ $errors->has('email') ? 'is-error' : '' }}">
                        <x-ui.icon name="mail" class="h-[18px] w-[18px]" />
                        <input wire:model="email" type="email" name="email" required autocomplete="email" inputmode="email" placeholder="Email" aria-label="Email">
                    </label>
                    @error('email')<span class="pa-err">{{ $message }}</span>@enderror
                </div>
                <button class="pa-btn pa-btn-primary pa-btn-lg mt-1.5 w-full" wire:loading.attr="disabled" wire:target="sendPasswordResetLink">Send reset link</button>
                <a href="{{ route('login') }}" wire:navigate class="pa-btn pa-btn-ghost w-full">Back to sign in</a>
            </form>
        </x-phone.auth>
    @endif
    <div class="{{ \App\Support\Portal::current() === \App\Support\Portal::SHOP ? 'hidden md:block' : '' }}">
    <div class="mb-4 text-sm text-muted">
        {{ __('Forgot your password? No problem. Just let us know your email address and we will email you a password reset link that will allow you to choose a new one.') }}
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form wire:submit="sendPasswordResetLink">
        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input wire:model="email" id="email" class="block mt-1 w-full" type="email" name="email" required autofocus />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <x-primary-button>
                {{ __('Email Password Reset Link') }}
            </x-primary-button>
        </div>
    </form>
</div>
</div>
