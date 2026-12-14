{{-- Inner pages on phones: the app's stack-screen header (back arrow, page title, search, cart).
     Shown instead of the website header below md; the five tab screens draw their own tops. --}}
@props(['title' => null])
@php
    $raw = trim(strip_tags(View::hasSection('title') ? View::yieldContent('title') : (string) $title));
    $name = config('app.name');
    // "Brake Pads | Panmotive" → "Brake Pads"; a bare "Panmotive" page shows the logo instead.
    $label = trim(preg_replace('/\s*[|·—-]\s*' . preg_quote($name, '/') . '.*$/u', '', $raw));
    $label = ($label === $name || request()->routeIs('products.show')) ? '' : $label;
    // The app's task screens (checkout, orders, messages, saved parts): centred title, nothing on the right.
    $plain = request()->routeIs('checkout.*', 'orders.*', 'messages.*', 'wishlist.*', 'wallet.index', 'plus.show', 'subscriptions.index', 'track.*', 'guides.*', 'fit-guarantee', 'compare.index', 'profile', 'account.delete', 'marketing.preferences', 'affiliate.dashboard');
    $label = match (true) {
        request()->routeIs('wishlist.*') => 'Saved parts',
        request()->routeIs('orders.index') => 'Orders',
        request()->routeIs('wallet.index') => 'Wallet & cashback',
        request()->routeIs('plus.show') => 'Panmotive Plus',
        request()->routeIs('subscriptions.index') => 'Subscribe & Save',
        request()->routeIs('track.form') => 'Track an order',
        request()->routeIs('guides.index') => 'Buying guides',
        request()->routeIs('guides.show') => 'Guide',
        request()->routeIs('fit-guarantee') => 'Fit Guarantee',
        request()->routeIs('compare.index') => 'Compare',
        request()->routeIs('marketing.preferences') => 'Notifications & emails',
        request()->routeIs('affiliate.dashboard') => 'Affiliate links',
        request()->routeIs('profile') => 'Profile & password',
        request()->routeIs('account.delete') => 'Delete account',
        default => $label,
    };
    $backTo = match (true) {
        request()->routeIs('orders.show', 'orders.pay', 'checkout.store') => route('orders.index'),
        request()->routeIs('checkout.*') => route('cart.index'),
        request()->routeIs('track.lookup') => route('track.form'),
        request()->routeIs('guides.show') => route('guides.index'),
        $plain => route('phone.account'),
        default => route('home'),
    };
@endphp
<header class="pa-backbar md:hidden">
    <button type="button" class="pa-iconbtn" aria-label="Back"
            onclick="if (history.length > 1 && document.referrer.indexOf(location.host) !== -1) history.back(); else location.href = '{{ $backTo }}'">
        <x-ui.icon name="arrow-left" class="h-[22px] w-[22px]" />
    </button>
    @if ($label !== '')
        <p class="pa-backbar-title {{ $plain ? 'text-center' : '' }}">{{ $label }}</p>
    @else
        <a href="{{ route('home') }}" class="flex-1" aria-label="{{ $name }} home"><x-ui.logo class="h-[22px]" /></a>
    @endif
    @if ($plain && request()->routeIs('guides.show'))
        <button type="button" class="pa-iconbtn" aria-label="Share"
                onclick="navigator.share ? navigator.share({ title: document.title, url: location.href }).catch(() => {}) : navigator.clipboard.writeText(location.href).then(() => window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Link copied' } })))">
            <x-ui.icon name="external" class="h-5 w-5" />
        </button>
    @elseif ($plain)
        <span class="pa-iconbtn pa-muted" aria-hidden="true">@if (request()->routeIs('checkout.*'))<x-ui.icon name="shield" class="h-5 w-5" />@endif</span>
    @else
    <a href="{{ route('phone.search') }}" class="pa-iconbtn" aria-label="Search"><x-ui.icon name="search" class="h-[22px] w-[22px]" /></a>
    <a href="{{ route('cart.index') }}" class="pa-iconbtn" x-data :aria-label="`Cart${$store.cart.count ? ', ' + $store.cart.count + ' items' : ''}`">
        <x-ui.icon name="cart" class="h-[22px] w-[22px]" />
        <span class="pa-badge" style="top: 2px; right: 0" x-show="$store.cart.count > 0" x-cloak x-text="$store.cart.count > 99 ? '99+' : $store.cart.count"></span>
    </a>
    @endif
</header>
