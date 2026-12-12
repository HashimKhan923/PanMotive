{{-- The app's floating tab bar (mobile/src/ui/TabBar.tsx), on phones only. --}}
@php
    $tabs = [
        ['home', 'grid', 'Home', route('home'), request()->routeIs('home')],
        ['search', 'search', 'Search', route('phone.search'), request()->routeIs('phone.search', 'products.index', 'landing.*', 'categories.*')],
        ['deals', 'tag', 'Deals', route('deals.index'), request()->routeIs('deals.*')],
        ['cart', 'cart', 'Cart', route('cart.index'), request()->routeIs('cart.*', 'checkout.*')],
        ['account', 'user', 'Account', route('phone.account'), request()->routeIs('phone.account', 'dashboard', 'profile', 'orders.*', 'wallet.*', 'wishlist.*', 'messages.*', 'login', 'register', 'subscriptions.*', 'marketing.preferences', 'affiliate.*')],
    ];
    $active = collect($tabs)->search(fn ($t) => $t[4]);
@endphp
<nav class="pa-tabbar-wrap md:hidden" aria-label="Main">
    <div class="pa-tabbar">
        @if ($active !== false)
            <span class="pa-tab-pill" style="left: calc({{ $active * 20 }}% + 8px)" aria-hidden="true"></span>
        @endif
        @foreach ($tabs as $i => [$key, $icon, $label, $url, $on])
            <a href="{{ $url }}" class="pa-tab {{ $active === $i ? 'is-active' : '' }}" @if ($active === $i) aria-current="page" @endif
               @if ($key === 'cart') x-data :aria-label="`Cart${$store.cart.count ? ', ' + $store.cart.count + ' items' : ''}`" @endif>
                <span class="relative">
                    <x-ui.icon :name="$icon" class="h-[22px] w-[22px]" />
                    @if ($key === 'cart')
                        <span class="pa-badge" x-show="$store.cart.count > 0" x-cloak x-text="$store.cart.count > 99 ? '99+' : $store.cart.count"></span>
                    @endif
                </span>
                <span>{{ $label }}</span>
            </a>
        @endforeach
    </div>
</nav>
