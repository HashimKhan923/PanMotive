<?php

use App\Models\User;
use App\Services\Marketing\ReferralService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    public string $ref = '';

    public function mount(): void
    {
        // Staff accounts are made by an admin, never by signing up on the console.
        abort_if(\App\Support\Portal::isAdmin(), 404);
        $this->ref = (string) request()->query('ref', '');
    }

    /**
     * Handle an incoming registration request.
     */
    public function register(): void
    {
        abort_if(\App\Support\Portal::isAdmin(), 404);

        // Slows down bots creating accounts in bulk: 10 sign-ups per network address an hour.
        $key = 'register:'.request()->ip();
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('email', 'Too many sign-ups from your network. Please try again later.');

            return;
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ]);

        $validated['password'] = Hash::make($validated['password']);

        \Illuminate\Support\Facades\RateLimiter::hit($key, 3600);
        event(new Registered($user = User::create($validated)));

        if ($this->ref !== '') {
            app(ReferralService::class)->trackSignup($this->ref, $user);
        }

        Auth::login($user);

        // On the seller portal a new account goes straight on to setting up the store.
        \App\Support\Portal::isSeller()
            ? $this->redirect(route('seller.onboarding.start'))
            : $this->redirect(route('dashboard', absolute: false), navigate: true);
    }
}; ?>

<div>
    @if (\App\Support\Portal::isSeller())
        <h1 class="text-2xl font-bold">Create your seller account</h1>
        <p class="mt-1 text-sm text-muted">Free to join. Next you'll set up your store and get approved.</p>
    @else
        <h1 class="text-2xl font-bold">Create your account</h1>
        <p class="mt-1 text-sm text-muted">Free to join. Escrow protection and cashback on every order.</p>
    @endif

    <form wire:submit="register" class="mt-6 space-y-4">
        <input type="hidden" wire:model="ref">

        <!-- Name -->
        <div>
            <x-input-label for="name" :value="__('Name')" />
            <x-text-input wire:model="name" id="name" type="text" name="name" required autofocus autocomplete="name" />
            <x-input-error :messages="$errors->get('name')" />
        </div>

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input wire:model="email" id="email" type="email" name="email" required autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" />
        </div>

        <!-- Password -->
        <div>
            <x-input-label for="password" :value="__('Password')" />
            <x-text-input wire:model="password" id="password" type="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" />
        </div>

        <!-- Confirm Password -->
        <div>
            <x-input-label for="password_confirmation" :value="__('Confirm Password')" />
            <x-text-input wire:model="password_confirmation" id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" />
        </div>

        <x-primary-button class="w-full !py-3">
            {{ __('Create account') }}
        </x-primary-button>

        <x-auth.google-button label="Sign up with Google" divider="before" />
        <p class="text-center text-xs text-muted">By creating an account you agree to our <a href="{{ route('terms') }}" class="underline underline-offset-2 hover:text-accent">Terms of Service</a> and <a href="{{ route('privacy') }}" class="underline underline-offset-2 hover:text-accent">Privacy Policy</a>.</p>

        <p class="text-center text-sm text-muted">
            {{ __('Already have an account?') }}
            <a href="{{ route('login') }}" wire:navigate class="font-medium text-fg underline underline-offset-2">{{ __('Log in') }}</a>
        </p>
    </form>
</div>
