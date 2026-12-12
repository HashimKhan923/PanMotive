{{-- The app's Home tab (mobile/src/app/(tabs)/index.tsx), section for section, from the same HomeFeed
     the app's /api/shop/v1/home endpoint uses — so a phone sees the same parts in the same order. --}}
@php
    $feed = app(\App\Services\Shop\HomeFeed::class)->build(auth()->user());
    $vehicle = $feed['vehicle'];
    $b = $feed['banners'];
    $slides = collect($b['hero'] ?? [])->filter(fn ($x) => $x->image_path)->values();
    $announcement = \App\Services\Shop\HomeFeed::announcement();
    $points = array_values(array_filter([config('marketplace.platform.hero_point_1'), config('marketplace.platform.hero_point_2'), config('marketplace.platform.hero_point_3')]));
    $recentCards = (function () {
        $list = app(\App\Services\RecentlyViewedService::class)->products(limit: 10);
        $present = new \App\Http\Resources\Shop\ShopPresenter;
        $present->prime($list);

        return $list->map(fn ($p) => $present->card($p))->values()->all();
    })();
    $vehicleShop = $vehicle ? route('products.index', ['vehicleId' => $vehicle['id']]) : null;
@endphp

<header class="pa-topbar" x-data="{ last: 0, hide: false }"
        @scroll.window.passive="const y = window.scrollY; if (y < 80) hide = false; else if (y - last > 6) hide = true; else if (last - y > 6) hide = false; last = y"
        :class="hide && 'is-hidden'">
    <a href="{{ route('home') }}" aria-label="{{ config('app.name') }} home"><x-ui.logo class="h-[22px]" /></a>
    <div class="flex gap-1.5">
        <button type="button" class="pa-iconbtn" @click="$store.theme.toggle()" :aria-label="$store.theme.dark ? 'Switch to light mode' : 'Switch to dark mode'">
            <x-ui.icon name="moon" class="h-[22px] w-[22px] dark:hidden" /><x-ui.icon name="sun" class="hidden h-[22px] w-[22px] dark:block" />
        </button>
        <a href="{{ route('wishlist.index') }}" class="pa-iconbtn" aria-label="Saved parts"><x-ui.icon name="heart" class="h-[22px] w-[22px]" /></a>
    </div>
</header>

{{-- Hero --}}
<section class="pa-heroblock">
    @if (filled(config('marketplace.platform.hero_badge')))
        <span class="pa-pillbadge"><x-ui.icon name="sparkles" class="h-4 w-4" /><span class="pa-small-s pa-muted">{{ config('marketplace.platform.hero_badge') }}</span></span>
    @endif
    <h1 class="pa-hero mt-4">{{ config('marketplace.platform.hero_line_1') }}@if (filled(config('marketplace.platform.hero_line_2')))<br>{{ config('marketplace.platform.hero_line_2') }}@endif
        @if (filled(config('marketplace.platform.hero_accent')))<span class="block text-[#E51B2B]">{{ config('marketplace.platform.hero_accent') }}</span>@endif
    </h1>
    @if (filled(config('marketplace.platform.hero_text')))
        <p class="pa-body pa-muted mt-3">{{ config('marketplace.platform.hero_text') }}</p>
    @endif

    <a href="{{ route('find-parts') }}" class="pa-garage {{ $vehicle ? 'border-line bg-surface' : 'border-[#E51B2B] bg-[#E51B2B]' }}"
       aria-label="{{ $vehicle ? 'Shopping for ' . $vehicle['label'] . '. Change vehicle' : 'Add your vehicle' }}">
        <span class="pa-garage-icon {{ $vehicle ? 'bg-surface-2' : 'bg-white/20' }}"><x-ui.icon name="vehicle" class="h-[22px] w-[22px] {{ $vehicle ? 'text-fg' : 'text-white' }}" /></span>
        <span class="min-w-0 flex-1">
            <span class="pa-tiny block text-[10px] {{ $vehicle ? 'pa-muted' : 'text-white/85' }}">{{ $vehicle ? 'Shopping for' : 'Find parts that fit' }}</span>
            <span class="pa-body-s block truncate {{ $vehicle ? 'text-fg' : 'text-white' }}">{{ $vehicle['label'] ?? 'Add your vehicle' }}</span>
        </span>
        <x-ui.icon :name="$vehicle ? 'chevron-right' : 'plus'" class="h-5 w-5 {{ $vehicle ? 'text-muted' : 'text-white' }}" />
    </a>

    @if ($points)
        <div class="pa-points">
            @foreach ($points as $pt)
                <div class="pa-point"><x-ui.icon name="check" class="h-4 w-4" /><span class="pa-small pa-muted">{{ $pt }}</span></div>
            @endforeach
        </div>
    @endif
</section>

@if ($slides->isNotEmpty())
    <div class="pa-heroslide">
        <x-home.hero-slider :slides="$slides"
            :effect="config('marketplace.platform.hero_slider_effect')"
            :seconds="config('marketplace.platform.hero_slider_seconds')"
            :captions="config('marketplace.platform.hero_slider_captions') === '1'" />
    </div>
@endif

@if ($announcement)
    @if ($announcement['link'])
        <a href="{{ $announcement['link'] }}" class="pa-announce"><span class="pa-small-s flex-1">{{ $announcement['text'] }}</span><x-ui.icon name="arrow-right" class="h-4 w-4" /></a>
    @else
        <div class="pa-announce"><span class="pa-small-s flex-1">{{ $announcement['text'] }}</span></div>
    @endif
@endif

<div style="height: 28px"></div>
<x-phone.section-title title="Shop by category" subtitle="Find parts and accessories by category." action="All" :href="route('phone.search')" />
<div class="pa-cats">
    @foreach ($feed['categories'] as $cat)
        <a href="{{ route('products.index', ['category' => $cat->slug]) }}" class="pa-cat">
            <span class="pa-cat-icon"><x-ui.icon :name="$cat->iconName()" class="h-[22px] w-[22px]" /></span>
            <span class="min-w-0 flex-1">
                <span class="pa-small-s line-clamp-2">{{ $cat->name }}</span>
                @isset($cat->listings_count)
                    <span class="pa-small pa-muted block text-[11px]">{{ number_format($cat->listings_count) }} {{ $cat->listings_count === 1 ? 'part' : 'parts' }}</span>
                @endisset
            </span>
        </a>
    @endforeach
</div>

@if (! empty($b['below_categories']))
    <div class="pa-gap"></div>
    <div class="pa-banners"><x-home.banners :banners="$b['below_categories']" /></div>
@endif

@if ($vehicle && $feed['for_vehicle'])
    <div class="pa-gap"></div>
    <x-phone.section-title title="For your vehicle" :subtitle="$vehicle['label']" action="See all" :href="$vehicleShop" />
    <x-phone.rail :products="$feed['for_vehicle']" :more="$vehicleShop" :more-hint="'All parts for your ' . $vehicle['label']" />
@endif

<div class="pa-gap"></div>
<x-phone.section-title title="Today's deals" action="See all deals" :href="route('deals.index')" />
<x-phone.rail :products="$feed['deals']" :more="route('deals.index')" more-hint="Every deal running now" />

@if (! empty($b['below_deals']))
    <div class="pa-gap"></div>
    <div class="pa-banners"><x-home.banners :banners="$b['below_deals']" /></div>
@endif

@if ($feed['from_followed'])
    <div class="pa-gap"></div>
    <x-phone.section-title title="From stores you follow" />
    <x-phone.rail :products="$feed['from_followed']" />
@endif

<div class="pa-gap"></div>
<x-phone.section-title title="New listings" action="Browse all parts" :href="route('products.index')" />
<x-phone.rail :products="$feed['new']" :more="route('products.index', ['sort' => 'newest'])" more-hint="Browse all new parts" />

@if ($recentCards)
    <div class="pa-gap"></div>
    <x-phone.section-title title="Recently viewed" />
    <x-phone.rail :products="$recentCards" />
@endif

@if (! empty($b['below_listings']))
    <div class="pa-gap"></div>
    <div class="pa-banners"><x-home.banners :banners="$b['below_listings']" /></div>
@endif

<div class="pa-gap"></div>
<div class="pa-trust">
    @foreach ([['shield', 'Payment held until delivery', 'Sellers are paid after your order is delivered.'], ['sparkles', 'Cashback on delivered orders', 'Cashback goes to your wallet. Use it at checkout.'], ['truck', 'Listed vehicle compatibility', 'Sellers list the vehicles a part fits. Check the list before ordering.']] as [$icon, $t, $body])
        <div class="flex gap-3">
            <span class="pa-cat-icon"><x-ui.icon :name="$icon" class="h-5 w-5" /></span>
            <div class="flex-1"><p class="pa-small-s">{{ $t }}</p><p class="pa-small pa-muted">{{ $body }}</p></div>
        </div>
    @endforeach
</div>
