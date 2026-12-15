<!DOCTYPE html>
<html lang="en" class="js{{ request()->cookie('pm-theme') !== 'light' ? ' dark' : '' }}" data-cart-count="{{ app(\App\Services\Cart\CartService::class)->itemCount() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Pages set these with @section (classic views), a <x-slot> (component views) or ->title() (Livewire pages). --}}
    @php
        $pageTitle = isset($title) && trim(strip_tags((string) $title)) !== '' ? $title : null;
        $pageDescription = isset($meta_description) && trim(strip_tags((string) $meta_description)) !== '' ? $meta_description : null;
    @endphp
    <title>@hasSection('title')@yield('title')@else{{ $pageTitle ?? config('app.name') . ' — Auto Parts for Every Vehicle' }}@endif</title>
    <meta name="description" content="@hasSection('meta_description')@yield('meta_description')@else{{ $pageDescription ?? 'Find parts and accessories for your vehicle. Panmotive is an automotive marketplace with independent sellers across the US.' }}@endif">

    {{-- No-flash theme --}}
    @include('layouts.partials.theme-init', ['defaultDark' => true])

    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#15191E">
    <link rel="icon" href="/favicon.ico" sizes="48x48">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">

    @include('layouts.partials.seo-head')
    @stack('structured_data')
    @include('layouts.partials.font-preload')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
@php
    // Phones copy the app: the five tab screens get the floating tab bar; every other page gets the
    // app's back-arrow top bar instead of the website header (resources/css/phone.css, under md).
    $phoneTab = request()->routeIs('home', 'phone.search', 'deals.index', 'cart.index', 'phone.account', 'dashboard');
@endphp
<body class="min-h-screen bg-bg text-fg{{ $phoneTab ? ' pa-has-tabbar' : '' }}{{ request()->routeIs('products.show') ? ' pa-has-buybar' : '' }}">
@include('partials.impersonation-banner')
<div class="hidden md:block">
@include('storefront.partials.announcement-bar')
    @include('storefront.partials.header')

    @livewire('storefront.garage-banner')
</div>
@unless ($phoneTab || request()->routeIs('products.index', 'products.show', 'checkout.confirmation', 'sellers.show', 'find-parts', 'help'))
    {{-- The shop and product screens draw their own tops, like the app. --}}
    <x-phone.top-bar :title="$pageTitle" />
@endunless

    <main>
        {{ $slot ?? '' }}
        @yield('content')
    </main>

    <div class="hidden md:block">@include('storefront.partials.footer')</div>
    @if ($phoneTab)
        <x-phone.tab-bar />
    @endif

    @unless (request()->routeIs('help'))
        @livewire('storefront.support-chat')
    @endunless

    <x-storefront.mini-cart />
    <x-ui.toaster />

    @php($pmCompare = app(\App\Support\Compare::class))
    <script type="application/json" id="compare-seed">@json(['ids' => $pmCompare->ids(), 'count' => $pmCompare->count(), 'max' => \App\Support\Compare::MAX])</script>

    @livewireScripts
    @stack('scripts')
</body>
</html>
