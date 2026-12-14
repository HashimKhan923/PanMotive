{{-- A seller's store = the app's (mobile/src/app/store/[slug].tsx). $phone is StorePage::header and $phoneCards
     the listings, the same data the app gets. Search and sort reload the page, so the list is always the server's. --}}
@php
    $s = $phone;
    // "4.8★ (12) · 30 listings · 5 followers · Usually replies within a day" (followers updates on follow).
    $before = collect([$s['rating'] > 0 ? number_format($s['rating'], 1).'★ ('.$s['rating_count'].')' : null, $s['listings'].' '.Str::plural('listing', $s['listings'])])->filter()->implode(' · ');
    $after = $s['reply_time'] ? ' · '.$s['reply_time'] : '';
    $sorts = ['' => 'Newest', 'price_asc' => 'Price ↑', 'price_desc' => 'Price ↓', 'rating' => 'Top rated'];
    $sort = (string) request('sort', '');
    $state = [
        'name' => $s['name'], 'following' => $s['following'], 'followers' => $s['followers'], 'signedIn' => auth()->check(),
        'followUrl' => route('sellers.follow', $sellerProfile), 'login' => route('login', ['redirect' => url()->current()]), 'shareUrl' => $s['share_url'],
    ];
    $note = $s['vacation_message'] ?? ($sellerProfile->activeAnnouncement() ?: null);
@endphp
<div class="md:hidden" x-data="paStore(@js($state))">
    <div class="pa-ptop">
        <button type="button" class="pa-round" aria-label="Back"
                onclick="if (history.length > 1 && document.referrer.indexOf(location.host) !== -1) history.back(); else location.href = '{{ route('home') }}'">
            <x-ui.icon name="arrow-left" class="h-5 w-5" />
        </button>
        <span class="flex-1"></span>
        <button type="button" class="pa-round" @click="share()" aria-label="Share store"><x-ui.icon name="external" class="h-[18px] w-[18px]" /></button>
    </div>

    <div class="pa-sbanner">
        @if ($s['banner'])
            <img src="{{ $s['banner'] }}" alt="" class="h-full w-full object-cover">
        @else
            <span class="pa-sbanner-cut" aria-hidden="true"></span><span class="pa-sbanner-line" aria-hidden="true"></span>
        @endif
    </div>

    <div class="px-4">
        <div class="-mt-10 flex items-end justify-between">
            <span class="pa-slogo">
                @if ($s['logo'])<img src="{{ $s['logo'] }}" alt="{{ $s['name'] }} logo">@else<span class="pa-h1 text-white">{{ mb_strtoupper(mb_substr($s['name'], 0, 1)) }}</span>@endif
            </span>
            <button type="button" class="pa-follow" :class="following && 'is-on'" @click="follow()" :disabled="busy" :aria-pressed="following">
                <x-ui.icon name="check" class="h-4 w-4" x-show="following" x-cloak />
                <x-ui.icon name="plus" class="h-4 w-4" x-show="!following" />
                <span class="pa-small-s" x-text="following ? 'Following' : 'Follow'">Follow</span>
            </button>
        </div>
        <h1 class="pa-h1 mt-2.5">{{ $s['name'] }}</h1>
        <p class="pa-small pa-muted mt-1" x-text="@js($before.' · ') + `${followers} ${followers === 1 ? 'follower' : 'followers'}` + @js($after)">{{ $before }} · {{ $s['followers'] }} followers{{ $after }}</p>
        @if ($s['headline'])
            <p class="pa-body-s mt-3">{{ $s['headline'] }}</p>
        @endif
        @if ($s['about'])
            <p class="pa-small pa-muted mt-1.5 line-clamp-4 whitespace-pre-line">{{ $s['about'] }}</p>
        @endif
        @if ($note)
            <div class="pa-snote mt-3 {{ $s['vacation_message'] ? 'is-away' : '' }}">
                <x-ui.icon :name="$s['vacation_message'] ? 'clock' : 'bell'" class="h-4 w-4 shrink-0" />
                <p class="pa-small flex-1">{{ $note }}</p>
            </div>
        @endif
        @foreach ($s['offers'] as $o)
            <button type="button" class="pa-coupon mt-3" @click="copy(@js($o['code']))" aria-label="Copy code {{ $o['code'] }}">
                <x-ui.icon name="tag" class="h-4 w-4 shrink-0" />
                <span class="pa-small-s tracking-wider">{{ $o['code'] }}</span>
                <span class="pa-small pa-muted flex-1 text-left">
                    {{ $o['type'] === 'percentage' ? rtrim(rtrim(number_format($o['value'], 2), '0'), '.').'% off' : '$'.rtrim(rtrim(number_format($o['value'], 2), '0'), '.').' off' }}{{ $o['min_order'] ? ' orders over $'.rtrim(rtrim(number_format($o['min_order'], 2), '0'), '.') : '' }}
                </span>
                <x-ui.icon name="copy" class="pa-muted h-4 w-4 shrink-0" />
            </button>
        @endforeach
        @if ($s['loyalty'])
            <div class="pa-snote mt-3">
                <x-ui.icon name="sparkles" class="h-4 w-4 shrink-0" />
                <p class="pa-small flex-1">Earn {{ $s['loyalty']['points_per_dollar'] }} points per $1 here.{{ $s['loyalty']['points'] !== null ? ' You have '.number_format($s['loyalty']['points']).' points.' : '' }}</p>
            </div>
        @endif
    </div>

    @if (count($s['featured']))
        <section class="mt-5">
            <h2 class="pa-h3 mb-2.5 px-4">Featured</h2>
            <x-phone.rail :products="$s['featured']" />
        </section>
    @endif

    <form method="GET" class="mt-5 grid gap-2.5 px-4" id="store-list">
        <label class="pa-vsearch !rounded-full">
            <x-ui.icon name="search" class="pa-muted h-[18px] w-[18px] shrink-0" />
            <input name="q" value="{{ request('q') }}" type="search" enterkeyhint="search" placeholder="Search this store" aria-label="Search this store" class="min-w-0 flex-1 border-0 bg-transparent p-0 text-base focus:ring-0">
        </label>
        @if ($sort !== '')<input type="hidden" name="sort" value="{{ $sort }}">@endif
        <div class="flex gap-2 overflow-x-auto">
            @foreach ($sorts as $key => $label)
                <a href="{{ request()->fullUrlWithQuery(['sort' => $key ?: null, 'page' => null]) }}#store-list" class="pa-schip {{ $sort === $key ? 'is-on' : '' }}" @if ($sort === $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </div>
    </form>

    <div class="mt-3 pb-10">
        @if (count($phoneCards))
            <div class="pa-grid">
                @foreach ($phoneCards as $p)
                    <x-phone.product-card :p="$p" style="width: auto" />
                @endforeach
            </div>
            @if ($products->hasPages())
                <div class="flex justify-center gap-2.5 px-4 pt-4">
                    @if ($products->previousPageUrl())<a href="{{ $products->previousPageUrl() }}#store-list" class="pa-btn pa-btn-outline">Previous</a>@endif
                    @if ($products->nextPageUrl())<a href="{{ $products->nextPageUrl() }}#store-list" class="pa-btn pa-btn-outline">Show more</a>@endif
                </div>
            @endif
        @else
            <div class="pa-empty">
                <span class="pa-empty-icon"><x-ui.icon name="store" class="h-8 w-8" /></span>
                <p class="pa-h3 mt-4">{{ request()->filled('q') ? 'Nothing matches' : 'No parts listed yet' }}</p>
                @if (request()->filled('q'))
                    <a href="{{ route('sellers.show', $sellerProfile) }}" class="pa-btn pa-btn-outline mt-5">Clear search</a>
                @endif
            </div>
        @endif
    </div>
</div>
