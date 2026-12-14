@props(['title', 'sub', 'tab' => null])
{{-- The app's sign-in screen frame (mobile/src/app/sign-in.tsx): logo + close, heading, Sign in / Create account tabs. --}}
@php
    $keep = array_filter(['redirect' => request('redirect'), 'ref' => request('ref')]);
@endphp
<div class="pa-auth md:hidden">
    <div class="flex items-center justify-between">
        <x-ui.logo class="h-[22px]" />
        <button type="button" class="pa-iconbtn -mr-2.5" aria-label="Close"
                onclick="if (history.length > 1 && document.referrer.indexOf(location.host) !== -1 && ! /\/(login|register|forgot-password)/.test(document.referrer)) history.back(); else location.href = '{{ route('home') }}'">
            <x-ui.icon name="x" class="h-[22px] w-[22px]" />
        </button>
    </div>
    <h1 class="pa-h1 mt-7">{{ $title }}</h1>
    <p class="pa-body pa-muted mt-1.5">{{ $sub }}</p>
    @if ($tab)
        <nav class="pa-tabs2" aria-label="Sign in or create an account">
            <a href="{{ route('login', $keep) }}" wire:navigate class="{{ $tab === 'login' ? 'is-on' : '' }}" @if ($tab === 'login') aria-current="page" @endif>Sign in</a>
            <a href="{{ route('register', $keep) }}" wire:navigate class="{{ $tab === 'register' ? 'is-on' : '' }}" @if ($tab === 'register') aria-current="page" @endif>Create account</a>
        </nav>
    @endif
    <div class="mt-5">{{ $slot }}</div>
    <p class="pa-muted mt-7 text-center text-[11px] leading-4">
        By continuing you agree to Panmotive's <a href="{{ route('terms') }}" class="underline">Terms</a> and <a href="{{ route('privacy') }}" class="underline">Privacy Policy</a>.
    </p>
</div>
