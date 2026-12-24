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
        // Like sign-in: a sign-up link can say where to go afterwards (e.g. back to checkout), only on our own site.
        $back = (string) request()->query('redirect', '');
        if ($back !== '' && parse_url($back, PHP_URL_HOST) === request()->getHost()) {
            session()->put('url.intended', $back);
        }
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
            : $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);
    }
}; ?>

<div>
    @if (\App\Support\Portal::current() === \App\Support\Portal::SHOP)
        <x-phone.auth title="Create your account" sub="Track orders, message sellers and earn cashback on delivered orders." tab="register">
            <form wire:submit="register" class="grid gap-3" x-data="{ show: false }">
                <div>
                    <label class="pa-field {{ $errors->has('name') ? 'is-error' : '' }}">
                        <x-ui.icon name="user" class="h-[18px] w-[18px]" />
                        <input wire:model="name" type="text" name="name" required autocomplete="name" placeholder="Full name" aria-label="Full name">
                    </label>
                    @error('name')<span class="pa-err">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="pa-field {{ $errors->has('email') ? 'is-error' : '' }}">
                        <x-ui.icon name="mail" class="h-[18px] w-[18px]" />
                        <input wire:model="email" type="email" name="email" required autocomplete="username" inputmode="email" placeholder="Email" aria-label="Email">
                    </label>
                    @error('email')<span class="pa-err">{{ $message }}</span>@enderror
                </div>
                <div>
                    {{-- One password box like the app; Show lets people check it, so it doubles as the confirmation. --}}
                    <label class="pa-field {{ $errors->has('password') ? 'is-error' : '' }}">
                        <x-ui.icon name="shield" class="h-[18px] w-[18px]" />
                        <input wire:model="password" @input="$wire.password_confirmation = $el.value" :type="show ? 'text' : 'password'" type="password" name="password" required autocomplete="new-password" placeholder="Password" aria-label="Password">
                        <button type="button" class="pa-small-s pa-muted" @click="show = ! show" x-text="show ? 'Hide' : 'Show'" :aria-label="show ? 'Hide password' : 'Show password'">Show</button>
                    </label>
                    @error('password')<span class="pa-err">{{ $message }}</span>@enderror
                </div>
                <button class="pa-btn pa-btn-primary pa-btn-lg mt-1.5 w-full" wire:loading.attr="disabled" wire:target="register">Create account</button>
            </form>
            <div class="mt-[22px] grid gap-3"><x-auth.google-button label="Sign up with Google" divider="before" /></div>
        </x-phone.auth>
    @endif
    <div class="{{ \App\Support\Portal::current() === \App\Support\Portal::SHOP ? 'hidden md:block' : '' }}">
    @if (\App\Support\Portal::isSeller())
        <h1 class="text-2xl font-bold">Create your seller account</h1>
        <p class="mt-1 text-sm text-muted">Free to join. Next you'll set up your store and get approved.</p>
    @else
        <h1 class="text-2xl font-bold">Create your account</h1>
        <p class="mt-1 text-sm text-muted">Free to join. Your payment is held until the part arrives, and you earn cashback on delivered orders.</p>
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
</div>
