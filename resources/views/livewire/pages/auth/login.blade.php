<?php

use App\Livewire\Forms\LoginForm;
use App\Support\Portal;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public LoginForm $form;

    /** Sign-in links can say where to go afterwards (e.g. back to checkout): only addresses on our own site. */
    public function mount(): void
    {
        $back = (string) request()->query('redirect', '');
        if ($back !== '' && parse_url($back, PHP_URL_HOST) === request()->getHost()) {
            session()->put('url.intended', $back);
        }
    }

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->form->authenticate();

        $user = auth()->user();

        Session::regenerate();

        // The admin console and the seller portal are separate apps with their own layout and scripts:
        // they need a full page load. An in-page (SPA) jump from this sign-in page left the seller
        // sidebar frozen with the loading bar stuck until a refresh. Only shoppers navigate in-page.
        $isStaff = $user->hasAnyRole(['super_admin', 'support_agent', 'finance', 'catalog_manager']);
        $default = match (true) {
            $isStaff => route('admin.dashboard'),
            Portal::isSeller() => route('seller.dashboard'),
            default => route('dashboard', absolute: false),
        };
        $intended = (string) session()->get('url.intended', $default);
        $intoPortal = $isStaff || Portal::isSeller()
            || str_contains($intended, '/seller') || str_contains($intended, '/admin')
            || str_starts_with((string) parse_url($intended, PHP_URL_HOST), 'sell.')
            || str_starts_with((string) parse_url($intended, PHP_URL_HOST), 'admin.');
        $this->redirectIntended(default: $default, navigate: ! $intoPortal);
    }
}; ?>

<div>
    @php($portal = Portal::current())
    @if ($portal === Portal::SHOP)
        <x-phone.auth title="Welcome back" sub="Sign in to track orders, manage saved parts and spend your cashback." tab="login">
            @if (session('status'))<p class="pa-good pa-small-s mb-3" role="status">{{ session('status') }}</p>@endif
            <form wire:submit="login" class="grid gap-3" x-data="{ show: false }" x-init="if (matchMedia('(max-width: 767px)').matches) $wire.form.remember = true">
                <div>
                    <label class="pa-field {{ $errors->has('form.email') ? 'is-error' : '' }}">
                        <x-ui.icon name="mail" class="h-[18px] w-[18px]" />
                        <input wire:model="form.email" type="email" name="email" required autocomplete="username" inputmode="email" placeholder="Email" aria-label="Email">
                    </label>
                    @error('form.email')<span class="pa-err">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="pa-field {{ $errors->has('form.password') ? 'is-error' : '' }}">
                        <x-ui.icon name="shield" class="h-[18px] w-[18px]" />
                        <input wire:model="form.password" :type="show ? 'text' : 'password'" type="password" name="password" required autocomplete="current-password" placeholder="Password" aria-label="Password">
                        <button type="button" class="pa-small-s pa-muted" @click="show = ! show" x-text="show ? 'Hide' : 'Show'" :aria-label="show ? 'Hide password' : 'Show password'">Show</button>
                    </label>
                    @error('form.password')<span class="pa-err">{{ $message }}</span>@enderror
                </div>
                <a href="{{ route('password.request') }}" wire:navigate class="pa-small-s justify-self-end underline">Forgot password?</a>
                <button class="pa-btn pa-btn-primary pa-btn-lg mt-1.5 w-full" wire:loading.attr="disabled" wire:target="login">Sign in</button>
            </form>
            <div class="mt-[22px] grid gap-3"><x-auth.google-button label="Continue with Google" divider="before" /></div>
        </x-phone.auth>
    @endif
    <div class="{{ $portal === Portal::SHOP ? 'hidden md:block' : '' }}">
    @if ($portal === Portal::ADMIN)
        <h1 class="text-2xl font-bold">Admin console</h1>
        <p class="mt-1 text-sm text-muted">Staff only. Staff accounts are created by an admin.</p>
    @elseif ($portal === Portal::SELLER)
        <h1 class="text-2xl font-bold">Seller login</h1>
        <p class="mt-1 text-sm text-muted">Log in to manage your store, orders and payouts.</p>
    @else
        <h1 class="text-2xl font-bold">Welcome back</h1>
        <p class="mt-1 text-sm text-muted">Log in to track orders, manage saved parts, and spend your cashback.</p>
    @endif

    <!-- Session Status -->
    <x-auth-session-status class="mb-4 mt-4" :status="session('status')" />

    <form wire:submit="login" class="mt-6 space-y-4">
        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input wire:model="form.email" id="email" type="email" name="email" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('form.email')" />
        </div>

        <!-- Password -->
        <div>
            <x-input-label for="password" :value="__('Password')" />
            <x-text-input wire:model="form.password" id="password" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('form.password')" />
        </div>

        <!-- Remember Me -->
        <div class="flex items-center justify-between">
            <label for="remember" class="inline-flex items-center gap-2 text-sm text-muted">
                <input wire:model="form.remember" id="remember" type="checkbox" class="rounded border-line text-accent focus:ring-accent" name="remember">
                {{ __('Remember me') }}
            </label>
            @if (Route::has('password.request'))
                <a class="text-sm font-medium text-fg underline underline-offset-2" href="{{ route('password.request') }}" wire:navigate>
                    {{ __('Forgot password?') }}
                </a>
            @endif
        </div>

        <x-primary-button class="w-full !py-3">
            {{ __('Log in') }}
        </x-primary-button>

        <x-auth.google-button label="Continue with Google" divider="before" />

        @if (Route::has('register') && $portal !== Portal::ADMIN)
            <p class="text-center text-sm text-muted">
                {{ $portal === Portal::SELLER ? 'New seller?' : 'New to Panmotive?' }}
                <a href="{{ route('register') }}" wire:navigate class="font-medium text-fg underline underline-offset-2">Create an account</a>
            </p>
        @endif
    </form>
</div>
</div>
