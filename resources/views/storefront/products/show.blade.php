<x-storefront-layout>
    {{-- What Google shows: built by Panmotive from the listing's facts, the same way for every seller. --}}
    <x-slot name="title">{{ \App\Support\Seo\ListingSeo::title($product) }} | {{ config('app.name') }}</x-slot>
    <x-slot name="meta_description">{{ \App\Support\Seo\ListingSeo::description($product) }}</x-slot>

    @php
        // Search engines: one canonical page per part (a Supply Network copy points at the supplier's
        // own listing), the product facts Google shows (price, stock, rating, shipping, returns,
        // vehicles it fits), breadcrumbs and the share picture. See App\Support\Seo.
        // The same part from several sellers (same brand + part number) is one product to Google:
        // copies point at the group's main listing. See App\Services\Seo\DuplicateGroups.
        $dupes = app(\App\Services\Seo\DuplicateGroups::class);
        $mainId = $product->source_product_id ? null : $dupes->mainFor($product);
        $canonicalSlug = match (true) {
            $product->source_product_id && $product->source !== null => $product->source->slug,
            $mainId !== null && $mainId !== $product->id => \App\Models\Product::whereKey($mainId)->value('slug') ?? $product->slug,
            default => $product->slug,
        };
        // Everyone else selling this part (stores reselling it + other sellers' own listings).
        $otherSellers = collect($phone['other_offers'] ?? app(\App\Services\Shop\OtherOffers::class)->for($product));
        \App\Support\Seo\Seo::page()
            ->canonical(route('products.show', $canonicalSlug))
            ->type('product')
            ->image($product->shippedProduct()->getFirstMediaUrl('images', 'webp') ?: null)
            ->breadcrumbs(array_values(array_filter([
                ['Home', route('home')],
                ['Shop', route('products.index')],
                $product->category?->parent ? [$product->category->parent->name, \App\Support\Seo\Seo::siteUrl().'/parts/'.$product->category->parent->slug] : null,
                $product->category ? [$product->category->name, \App\Support\Seo\Seo::siteUrl().'/parts/'.$product->category->slug] : null,
                [$product->title, route('products.show', $product->slug)],
            ])))
            ->schema(\App\Support\Seo\ProductSchema::for($product));
        // Quality gate: a listing missing the basics (photo, description, fitment…) still sells here,
        // but stays out of Google until the seller completes it.
        if (! \App\Support\Seo\ListingSeo::isReady($product)) {
            \App\Support\Seo\Seo::page()->noindex();
        }
    @endphp

    @php
        $media = $product->getMedia('images');
        // Match AddToCartButton::mount()'s default-selection logic, so the gallery
        // opens on the right photo instead of flashing the generic one first.
        $defaultVariant = $product->activeVariants()->where('quantity', '>', 0)->first()
            ?? $product->activeVariants()->first();
        $mainUrl = $defaultVariant?->imageUrl('webp')
            ?: ($media->first()?->getUrl('webp') ?: $product->getFirstMediaUrl('images') ?: '');
    @endphp

    {{-- Phones: the app's product screen (storefront/phone/product.blade.php). Reviews and Q&A below are shared. --}}
    @include('storefront.phone.product', ['d' => $phone])

    <div class="container-x md:py-6 lg:pb-10 lg:pt-5">
        <nav class="hidden text-xs text-muted md:block" data-reveal>
            <a href="{{ route('home') }}" class="pm-tap relative hover:text-accent">Home</a> <span class="mx-1.5">/</span>
            <a href="{{ route('products.index') }}" class="pm-tap relative hover:text-accent">Shop</a>
            @if ($product->category)
                <span class="mx-1.5">/</span>
                <a href="{{ route('products.index', ['category' => $product->category->slug]) }}" class="hover:text-accent">{{ $product->category->name }}</a>
            @endif
        </nav>

        {{-- Wide screens: the photo is as tall as the screen allows (so the whole photo, title, price and Add to
             cart show without scrolling), up to 1.12x as wide as tall and at most ~56% of the page, with the
             thumbnails in a column on its left. Its column is exactly as wide as the photo, so the gap to the
             buy box is the same with one photo or many, and it stays in view while the buy box scrolls by. --}}
        <div class="mt-4 hidden grid-cols-1 gap-10 md:grid lg:mt-3 lg:grid-cols-[auto_minmax(0,1fr)]" x-data="{ active: '{{ $mainUrl }}' }"
             x-init="$watch('active', () => {
                 const img = document.querySelector('#pdp-hero-{{ $product->id }} img.zoom-img');
                 if (img && ! matchMedia('(prefers-reduced-motion: reduce)').matches)
                     img.animate([{ opacity: .2, transform: 'scale(1.03)', filter: 'blur(6px)' }, { opacity: 1, transform: 'scale(1)', filter: 'blur(0)' }],
                                 { duration: 420, easing: 'cubic-bezier(.22,1,.36,1)' });
             })"
             x-on:variant-image-changed.window="if ($event.detail.productId === {{ $product->id }}) active = $event.detail.url">
            {{-- gallery --}}
            <div data-reveal="slide-right" data-fit-top="parent"
                 class="min-w-0 lg:sticky lg:top-[calc(var(--site-header-h,6.75rem)+1rem)] lg:flex lg:items-start lg:gap-3 lg:self-start"
                 {{-- --fit-top: where this starts (measureFitTop). Content width = min(100vw, 80rem) - 4rem. --}}
                 style="--pdp-photo-h: max(20rem, calc(100svh - var(--fit-top, 12rem) - 1.5rem));
                        --pdp-photo-w: min(calc(var(--pdp-photo-h) * 1.12), calc((min(100vw, 80rem) - 4rem) * .56{{ $media->count() > 1 ? ' - 5.25rem' : '' }}))">
                <div class="min-w-0">
                <div id="pdp-hero-{{ $product->id }}" class="card relative aspect-square overflow-hidden lg:aspect-auto lg:h-[min(var(--pdp-photo-h),var(--pdp-photo-w))] lg:w-[var(--pdp-photo-w)]"
                     x-data="{ z: false, ox: '50%', oy: '50%' }"
                     @mousemove="const r = $el.getBoundingClientRect(); ox = ((($event.clientX - r.left) / r.width) * 100) + '%'; oy = ((($event.clientY - r.top) / r.height) * 100) + '%'"
                     @mouseenter="z = true" @mouseleave="z = false">
                    <img :src="active" src="{{ $mainUrl }}" alt="{{ \App\Support\Seo\ListingSeo::imageAlt($product) }}" width="800" height="800"
                         data-vt-hero style="view-transition-name: product-hero"
                         fetchpriority="high" class="zoom-img h-full w-full object-cover"
                         :style="z ? `transform: scale(2); transform-origin: ${ox} ${oy}` : ''">
                </div>
                </div>
                @if ($media->count() > 1)
                    {{-- Square (1:1) thumbnails: five to a row under the photo on phones, a column on its left on wide screens. --}}
                    <div class="mt-3 grid grid-cols-4 gap-3 sm:grid-cols-5 lg:order-first lg:mt-0 lg:flex lg:max-h-[min(var(--pdp-photo-h),var(--pdp-photo-w))] lg:w-[4.5rem] lg:shrink-0 lg:flex-col lg:overflow-y-auto lg:[scrollbar-width:none]">
                        @foreach ($media as $m)
                            <button type="button" @click="active = '{{ $m->getUrl('webp') ?: $m->getUrl() }}'"
                                    aria-label="Show photo {{ $loop->iteration }}"
                                    class="aspect-square w-full shrink-0 overflow-hidden rounded-xl border-2 bg-surface transition hover:border-fg/40"
                                    :class="active === '{{ $m->getUrl('webp') ?: $m->getUrl() }}' ? 'border-accent' : 'border-line'">
                                <img src="{{ $m->getUrl('thumb') ?: $m->getUrl() }}" alt="" class="h-full w-full object-cover">
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- buy box --}}
            <div data-reveal="slide-up" class="flex flex-col">
                @if ($fits = $product->vehicleLabel())
                    <span class="text-xs font-semibold uppercase tracking-[.14em] text-accent">Fits {{ $fits }}</span>
                @endif
                <h1 class="mt-1.5 text-xl font-semibold leading-snug tracking-tight [overflow-wrap:anywhere] sm:text-2xl sm:leading-[1.25]">{{ $product->title }}</h1>

                <div class="mt-2 flex flex-wrap items-center gap-3 text-sm text-muted">
                    @if ($product->seller?->sellerProfile?->rating > 0)
                        <x-ui.rating :value="$product->seller->sellerProfile->rating" :count="$product->seller->sellerProfile->rating_count" />
                        <span class="text-line">|</span>
                    @endif
                    <span>{{ $product->conditionLabel() }}</span>
                    @if ($product->part_number)<span class="text-line">|</span> <span>Part #{{ $product->part_number }}</span>@endif
                    @if ($product->oem_number)<span class="text-line">|</span> <span>OEM #{{ $product->oem_number }}</span>@endif
                </div>

                @php($pv = $product->activeVariants)
                <div class="mt-5 flex items-end gap-3">
                    @if ($pv->isNotEmpty())
                        @php($lo = $pv->min(fn ($v) => $v->effectivePrice()))
                        @php($hi = $pv->max(fn ($v) => $v->effectivePrice()))
                        <span class="text-2xl font-bold tracking-tight">
                            ${{ number_format($lo, 2) }}@if ($hi > $lo) <span class="text-muted">– ${{ number_format($hi, 2) }}</span>@endif
                        </span>
                    @else
                        <x-ui.price :price="$product->price" :sale="$product->liveSalePrice()" :basis="$product->priceBasis()" size="text-2xl tracking-tight" />
                    @endif
                </div>

                @php($saleEvent = $product->activeSaleEvent())
                @php($dealEnds = $product->isOnDeal() ? $product->deal_ends_at : null)
                @if ($dealEnds)
                    <div class="pm-grain relative mt-3 flex flex-wrap items-center justify-between gap-2 overflow-hidden rounded-xl bg-gradient-to-r from-accent to-accent-pressed px-4 py-2.5 text-white"
                         x-data="{ left: {{ max(0, $dealEnds->getTimestamp() - now()->getTimestamp()) }},
                                   get d() { return Math.floor(this.left / 86400) }, get h() { return Math.floor(this.left % 86400 / 3600) },
                                   get m() { return Math.floor(this.left % 3600 / 60) }, get s() { return this.left % 60 } }"
                         x-init="setInterval(() => left = Math.max(0, left - 1), 1000)">
                        <span class="text-sm font-bold">{{ $saleEvent?->name ?? 'Limited-time deal' }}</span>
                        <span class="flex items-center gap-1 font-mono text-sm font-bold tabular-nums" aria-label="Time left">
                            <template x-if="d > 0"><span><span x-text="d"></span>d</span></template>
                            <span class="rounded bg-black/20 px-1.5"><span x-text="String(h).padStart(2, '0')"></span></span>:
                            <span class="rounded bg-black/20 px-1.5"><span x-text="String(m).padStart(2, '0')"></span></span>:
                            <span class="rounded bg-black/20 px-1.5"><span x-text="String(s).padStart(2, '0')"></span></span>
                        </span>
                    </div>
                @endif

                @php($pdpStock = $pv->isNotEmpty() ? $pv->sum('quantity') : $product->quantity)
                <div class="mt-3 flex items-center gap-2 text-sm">
                    @if ($pdpStock > 0)
                        <span class="inline-flex items-center gap-1.5 font-semibold text-emerald-600 dark:text-emerald-400">
                            <span class="h-2 w-2 rounded-full bg-emerald-500"></span> In stock
                        </span>
                        @if ($pdpStock <= 5)<span class="text-muted">— only {{ $pdpStock }} left</span>@endif
                    @else
                        <span class="font-semibold text-rose-500">Out of stock</span>
                    @endif
                </div>

                {{-- A Supply Network listing ships from the supplier; this store sells it. --}}
                @php($shipped = $product->shippedProduct())
                @php($sp = $shipped->seller?->sellerProfile)
                @if ($shipped->id !== $product->id)
                    <p class="mt-2 inline-flex flex-wrap items-center gap-x-1.5 text-sm text-muted">
                        <x-ui.icon name="store" class="w-4 h-4" /> Sold by
                        <a href="{{ route('sellers.show', $product->seller->sellerProfile) }}" class="font-medium text-fg hover:text-accent">{{ $product->seller->sellerProfile->business_name }}</a>
                    </p>
                @endif
                <p class="mt-2 inline-flex flex-wrap items-center gap-x-1.5 text-sm text-muted">
                    <x-ui.icon name="truck" class="w-4 h-4" /> Ships from
                    @if ($sp?->slug)
                        <a href="{{ route('sellers.show', $sp) }}" class="font-medium text-fg hover:text-accent">{{ $sp->business_name }}</a>
                    @else
                        {{ $sp?->business_name ?? 'a verified seller' }}
                    @endif
                    @php($handling = $shipped->effectiveHandlingDays())
                    · ships {{ $handling <= 0 ? 'same day' : 'within '.$handling.' business '.Str::plural('day', $handling) }}
                    @php($shipPolicy = app(\App\Services\Shipping\ShippingEstimateService::class)->policyForProduct($shipped))
                    @if ($shipPolicy?->method() === 'free')
                        · <span class="font-medium text-emerald-600">Free shipping</span>
                    @endif
                </p>
                @php($etaFrom = now()->addWeekdays(max(0, $handling) + 2))
                @php($etaTo = now()->addWeekdays(max(0, $handling) + 5))
                <p class="mt-1.5 inline-flex items-center gap-1.5 text-sm">
                    <x-ui.icon name="clock" class="w-4 h-4 text-fg" />
                    <span>Get it <strong>{{ $etaFrom->format('D, M j') }} – {{ $etaTo->format('D, M j') }}</strong></span>
                    <span class="text-xs text-muted">(estimate)</span>
                </p>
                @if ($shipPolicy?->excluded_states)
                    <p class="mt-1 text-xs text-muted">Doesn't ship to: {{ implode(', ', $shipPolicy->excluded_states) }}</p>
                @endif

                {{-- Other ways to buy this part: stores reselling it, and other sellers listing the same part. --}}
                @if ($otherSellers->isNotEmpty())
                    <div class="mt-4 rounded-xl border border-line p-4" x-data="{ all: false }">
                        <p class="text-sm font-semibold">Also sold by {{ $otherSellers->count() }} other {{ Str::plural('store', $otherSellers->count()) }}</p>
                        <ul class="mt-2 divide-y divide-line text-sm">
                            @foreach ($otherSellers as $o)
                                <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2" @if ($loop->index >= 3) x-show="all" x-cloak @endif>
                                    <span class="min-w-0">
                                        <span class="font-medium">{{ $o['store'] }}</span>
                                        @if ($o['rating_count'])<span class="text-xs text-muted"> · ★ {{ number_format($o['rating'], 1) }}</span>@endif
                                        <span class="block text-xs text-muted">
                                            {{ $o['condition'] }}
                                            · {{ $o['paused'] ? 'Away, not taking orders' : ($o['in_stock'] ? 'In stock' : 'Out of stock') }}
                                            · {{ $o['shipping'] <= 0 ? 'Free shipping' : '+$'.number_format($o['shipping'], 2).' shipping' }}
                                            @if ($o['ships_from']) · Ships from {{ $o['ships_from'] }} @endif
                                        </span>
                                    </span>
                                    <a href="{{ route('products.show', $o['slug']) }}" class="shrink-0 font-semibold tabular-nums hover:text-accent">${{ number_format($o['price'], 2) }} <span class="text-xs font-normal text-accent">View</span></a>
                                </li>
                            @endforeach
                        </ul>
                        @if ($otherSellers->count() > 3)
                            <button type="button" x-show="!all" @click="all = true" class="mt-1 text-xs font-semibold text-accent hover:underline">Show all {{ $otherSellers->count() }}</button>
                        @endif
                    </div>
                @endif

                @if ($sp?->isOnVacation())
                    <p class="mt-2 inline-flex items-start gap-2 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-700 dark:text-amber-400">
                        <x-ui.icon name="clock" class="mt-0.5 w-4 h-4 shrink-0" />
                        {{ $sp->vacation_message ?: 'This seller is away — dispatch may be delayed.' }}
                        @if ($sp->vacation_until) (back {{ $sp->vacation_until->format('M j') }}) @endif
                        @if ($sp->salesPaused()) <strong>Not taking new orders until then.</strong> @endif
                    </p>
                @endif

                <div class="mt-5 flex gap-2.5" data-buy-anchor>
                    <div class="flex-1">
                        @livewire('storefront.add-to-cart-button', ['product' => $product], key('atc-'.$product->id))
                    </div>
                    <div class="shrink-0">
                        <x-ui.wishlist-heart :product-id="$product->id" size="lg" />
                    </div>
                </div>

                @if ($product->accepts_offers && $pv->isEmpty())
                    @livewire('storefront.make-offer', ['product' => $product], key('offer-'.$product->id))
                @endif

                @if ($product->quantity > 0 && $pv->isEmpty() && $product->subscription_enabled && \App\Services\Orders\CheckoutService::isOpen())
                    @php($snsPct = rtrim(rtrim(number_format((float) $product->subscription_discount_pct, 2), '0'), '.'))
                    <div class="mt-3 rounded-2xl border border-line bg-surface p-4" x-data="{ open: false }">
                        <button type="button" @click="open = !open" class="flex w-full items-center justify-between text-sm font-semibold">
                            <span class="inline-flex items-center gap-2">
                                <x-ui.icon name="refresh" class="w-4 h-4 text-fg" />
                                Subscribe &amp; Save {{ $snsPct }}%
                            </span>
                            <x-ui.icon name="chevron-down" class="w-4 h-4 transition" ::class="open && 'rotate-180'" />
                        </button>
                        <div x-show="open" x-cloak x-transition class="mt-3">
                            @auth
                                <form method="POST" action="{{ route('subscriptions.store') }}" class="flex flex-wrap items-end gap-2">
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $product->id }}">
                                    <label class="text-xs text-muted">Qty
                                        <input type="number" name="quantity" value="1" min="1" max="20" class="input mt-1 h-9 w-16 py-0 text-sm">
                                    </label>
                                    <label class="text-xs text-muted">Deliver
                                        <select name="interval_days" class="input mt-1 h-9 w-auto py-0 text-sm">
                                            @foreach (\App\Models\Subscription::INTERVALS as $days => $label)
                                                <option value="{{ $days }}" @selected($days === 30)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <button class="btn-outline btn-sm">Start subscription</button>
                                </form>
                                <p class="mt-2 text-xs text-muted">Locks in {{ $snsPct }}% off every delivery. Skip or cancel anytime.</p>
                            @else
                                <p class="text-xs text-muted"><a href="{{ route('login') }}" class="text-fg underline underline-offset-2">Sign in</a> to set up recurring delivery and save {{ $snsPct }}% on every order.</p>
                            @endauth
                        </div>
                    </div>
                @endif

                <div class="mt-3 flex flex-wrap items-center gap-4">
                    <x-ui.compare-btn :product-id="$product->id" />
                    @livewire('storefront.message-seller', ['product' => $product], key('msg-'.$product->id))
                    <a href="{{ route('track.form') }}" class="inline-flex items-center gap-1.5 text-xs font-medium text-muted hover:text-fg">
                        <x-ui.icon name="truck" class="w-4 h-4" /> Track an order
                    </a>
                </div>

                {{-- The store selling this listing (a reseller on a Supply Network copy): the one buyers follow and message. --}}
                @php($store = $product->seller?->sellerProfile)
                @if ($store && $store->slug)
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line bg-surface p-4">
                        @if ($storeLogo = $store->logoUrl())
                            <img src="{{ $storeLogo }}" alt="" class="h-11 w-11 shrink-0 rounded-xl border border-line bg-surface object-contain" loading="lazy">
                        @endif
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('sellers.show', $store) }}" class="font-semibold hover:text-accent">{{ $store->business_name }}</a>
                            @if ($store->hasBadge())
                                <span class="pill ml-1 !bg-surface-2 !text-fg">{{ $store->tierLabel() }}</span>
                            @endif
                            @if ($store->rating_count > 0)
                                <span class="ml-1 text-xs text-muted">{{ number_format($store->rating, 1) }}★ ({{ $store->rating_count }})</span>
                            @endif
                            @if ($reply = $store->responseLabel())
                                <p class="mt-0.5 inline-flex items-center gap-1 text-xs text-muted"><x-ui.icon name="message" class="w-4 h-4" /> {{ $reply }}</p>
                            @endif
                        </div>
                        @livewire('storefront.follow-store', ['sellerId' => $product->seller_id], key('follow-'.$product->id))
                    </div>
                @endif

                {{-- Will this fit my vehicle? --}}
                @include('storefront.products.partials.fitment-check')

                @if ($product->volumeDiscounts->isNotEmpty())
                    <div class="mt-4 rounded-2xl border border-line bg-surface p-4">
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">Buy more, save more</p>
                        <div class="mt-2 flex flex-wrap gap-2 text-sm">
                            @foreach ($product->volumeDiscounts as $tier)
                                <span class="rounded-lg bg-surface-2 px-2.5 py-1">
                                    {{ $tier->min_quantity }}+ →
                                    <span class="font-semibold">${{ number_format($tier->unitPrice($product->effectivePrice()), 2) }}</span> ea
                                </span>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($bundles->isNotEmpty())
                    <div class="mt-4 space-y-2">
                        @foreach ($bundles as $bundle)
                            <div class="rounded-2xl border border-dashed border-accent/40 bg-accent/5 p-4">
                                <p class="text-sm font-semibold">{{ $bundle->title }}</p>
                                <p class="mt-1 text-xs text-muted">{{ $bundle->products->pluck('title')->join(' + ') }}</p>
                                <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-sm">
                                        <span class="text-muted line-through">${{ number_format($bundle->fullPrice(), 2) }}</span>
                                        <span class="ml-1 font-bold text-accent">${{ number_format($bundle->discountedPrice(), 2) }}</span>
                                        <span class="ml-1 text-xs text-emerald-600">save ${{ number_format($bundle->savings(), 2) }}</span>
                                    </p>
                                    @if ($bundle->products->contains(fn ($p) => $p->hasVariants()))
                                        <span class="text-xs text-muted">Add each item to pick its options</span>
                                    @else
                                        <form method="POST" action="{{ route('cart.add-bundle', $bundle) }}">
                                            @csrf
                                            <button class="btn-accent btn-sm"><x-ui.icon name="cart" class="w-4 h-4" /> Add bundle to cart</button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="mt-6 grid grid-cols-2 gap-3 rounded-2xl border border-line bg-surface p-4 text-xs text-muted">
                    <span class="inline-flex items-center gap-2"><x-ui.icon name="shield" class="w-4 h-4 text-fg" /> Payment held until delivery</span>
                    <span class="inline-flex items-center gap-2"><x-ui.icon name="sparkles" class="w-4 h-4 text-fg" /> Cashback on delivery</span>
                    <span class="inline-flex items-center gap-2"><x-ui.icon name="check" class="w-4 h-4 text-fg" /> {{ max((int) config('marketplace.returns.window_days', 30), (int) ($sp?->return_window_days ?? 30)) }}-day returns{{ $sp?->return_shipping === 'seller' ? ' · free' : '' }}</span>
                    <span class="inline-flex items-center gap-2"><x-ui.icon name="check" class="w-4 h-4 text-fg" /> Verified seller</span>
                </div>
            </div>
        </div>

        {{-- ===== details ===== --}}
        <div class="mt-4 grid grid-cols-1 gap-12 md:mt-14 lg:grid-cols-[minmax(0,1fr)_340px]">
            <div class="space-y-12">
                @if ($product->description)
                    <section class="hidden md:block" data-reveal>
                        <h2 class="text-lg font-bold">Description</h2>
                        <x-ui.rich-text :content="$product->description" class="mt-3" />
                        @if (is_array($product->bullet_points) && count($product->bullet_points))
                            <ul class="mt-4 space-y-1.5 text-sm">
                                @foreach ($product->bullet_points as $bp)
                                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 w-4 h-4 shrink-0 text-fg" /> {{ $bp }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @endif

                @if ($product->attributeValues->isNotEmpty())
                    <section class="hidden md:block" data-reveal>
                        <h2 class="text-lg font-bold">Specifications</h2>
                        <dl class="mt-3 divide-y divide-line overflow-hidden rounded-xl border border-line text-sm">
                            @foreach ($product->attributeValues as $av)
                                <div class="flex justify-between gap-4 bg-surface px-4 py-2.5">
                                    <dt class="text-muted">{{ $av->attribute?->name }}</dt>
                                    <dd class="font-medium">{{ $av->value }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </section>
                @endif

                <section class="hidden md:block" data-reveal>
                    <h2 class="text-lg font-bold">Vehicle fitment</h2>
                    @if ($product->fitments->isNotEmpty())
                        <div class="mt-3 overflow-x-auto rounded-xl border border-line">
                            <table class="w-full text-sm">
                                <thead class="bg-surface-2 text-left text-xs uppercase text-muted">
                                    <tr><th class="px-4 py-2">Year</th><th class="px-4 py-2">Make</th><th class="px-4 py-2">Model</th><th class="px-4 py-2">Engine</th><th class="px-4 py-2">Position</th></tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    @php($landingMap = app(\App\Services\Seo\LandingPages::class)->map())
                                    @foreach ($product->fitments as $v)
                                        {{-- Each fitting vehicle links to its own page of parts once that page has enough listings. --}}
                                        @php($vehiclePage = ($v->make && $v->model && ($landingMap['year']["{$v->vehicle_make_id}/{$v->vehicle_model_id}/{$v->year}"] ?? 0) >= app(\App\Services\Seo\LandingPages::class)->minIndex()) ? \App\Support\Seo\Seo::siteUrl().'/parts/'.$v->make->slug.'/'.$v->model->slug.'/'.$v->year : null)
                                        <tr class="bg-surface">
                                            <td class="px-4 py-2">@if ($vehiclePage)<a href="{{ $vehiclePage }}" class="font-medium hover:text-accent" title="All parts for the {{ $v->year }} {{ $v->make->name }} {{ $v->model->name }}">{{ $v->year }}</a>@else{{ $v->year }}@endif</td>
                                            <td class="px-4 py-2">{{ $v->make?->name }}</td>
                                            <td class="px-4 py-2">@if ($vehiclePage)<a href="{{ $vehiclePage }}" class="hover:text-accent">{{ $v->model?->name }}</a>@else{{ $v->model?->name }}@endif</td>
                                            <td class="px-4 py-2">{{ $v->engine?->name ?? '—' }}</td>
                                            <td class="px-4 py-2">{{ $v->pivot->position ?? '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="mt-3 text-sm text-muted">The seller hasn't published specific fitment data for this part. Contact them to confirm compatibility with your vehicle.</p>
                    @endif
                </section>

                {{-- A resold listing shares its supplier's reviews and questions: same part, and the supplier answers. --}}
                <span id="reviews" class="block scroll-mt-20"></span>
                @livewire('storefront.product-reviews', ['product' => $product->shippedProduct()], key('reviews-'.$product->id))

                @livewire('storefront.product-questions', ['product' => $product->shippedProduct()], key('qa-'.$product->id))
            </div>

            {{-- related --}}
            {{-- Only parts that suit the same vehicle: real "bought together" items, else other parts for this
                 vehicle; never parts for some other car. --}}
            @php($companions = app(\App\Services\Recommendations\RecommendationService::class)->companions($product))
            <aside class="hidden md:block" data-reveal>
                <h2 class="text-sm font-bold uppercase tracking-wide text-muted">{{ $companions['title'] }}</h2>
                <div class="mt-4 space-y-3">
                    @forelse ($companions['items'] as $r)
                        <a href="{{ route('products.show', $r->slug) }}" class="flex gap-3 rounded-xl border border-line bg-surface p-3 hover:shadow-card">
                            <img src="{{ $r->getFirstMediaUrl('images', 'thumb') ?: $r->getFirstMediaUrl('images') }}" alt="" width="56" height="56" loading="lazy" decoding="async" class="h-14 w-14 shrink-0 rounded-lg object-cover">
                            <div class="min-w-0">
                                <p class="line-clamp-2 text-xs font-medium">{{ $r->title }}</p>
                                <p class="mt-0.5 text-xs font-bold text-accent">${{ number_format($r->effectivePrice(), 2) }}</p>
                            </div>
                        </a>
                    @empty
                        <p class="text-sm text-muted">No related parts yet.</p>
                    @endforelse
                </div>
            </aside>
        </div>

        {{-- Phones: the app's rows under a product (same data as the app's /related). --}}
        <div class="-mx-4 md:hidden">
            @foreach ([[$phoneRelated['frequently_bought'], $phoneRelated['frequently_bought_title'] ?: 'Frequently bought together', null], [$phoneRelated['also_viewed'], 'Shoppers also viewed', null], [$phoneRelated['related'], 'More like this', true], [$phoneRecent, 'Recently viewed', null]] as [$rowCards, $rowTitle, $rowMore])
                @if (! empty($rowCards))
                    <div class="pa-gap"></div>
                    <x-phone.section-title :title="$rowTitle" />
                    <x-phone.rail :products="$rowCards" :more="$rowMore ? route('products.index', $product->category ? ['category' => $product->category->slug] : []) : null" :more-hint="$product->category ? 'All ' . $product->category->name : 'Browse all parts'" />
                @endif
            @endforeach
            <div class="pa-gap"></div>
        </div>

        @php($alsoViewed = \App\Models\Product::primeForCards(app(\App\Services\Recommendations\RecommendationService::class)->alsoViewed($product->id)))
        @if ($alsoViewed->isNotEmpty())
            <section class="mt-16 hidden md:block" data-reveal>
                <h2 class="text-lg font-bold">Customers also viewed</h2>
                <div class="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                    @foreach ($alsoViewed as $r)
                        <x-product-card :product="$r" wire:key="alsoviewed-{{ $r->id }}" />
                    @endforeach
                </div>
            </section>
        @endif

        @if ($recent->isNotEmpty())
            <section class="mt-16 hidden md:block" data-reveal>
                <h2 class="text-lg font-bold">Recently viewed</h2>
                <div class="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                    @foreach ($recent as $r)
                        <x-product-card :product="$r" wire:key="recent-{{ $r->id }}" />
                    @endforeach
                </div>
            </section>
        @endif
    </div>
    @if ($pdpStock > 0 && ! $sp?->salesPaused())
        <div data-sticky-buy aria-hidden="true" x-data
             class="pm-sticky-buy fixed hidden md:block inset-x-0 bottom-0 z-40 border-t border-line bg-surface/90 backdrop-blur-xl">
            <div class="container-x flex items-center gap-3 py-2.5">
                <img src="{{ $mainUrl }}" alt="" width="40" height="40" loading="lazy" decoding="async" class="h-10 w-10 shrink-0 rounded-lg object-cover">
                <p class="hidden min-w-0 flex-1 truncate text-sm font-semibold sm:block">{{ $product->title }}</p>
                <span class="ml-auto text-lg font-bold sm:ml-0">${{ number_format($pv->isNotEmpty() ? $pv->min(fn ($v) => $v->effectivePrice()) : $product->effectivePrice(), 2) }}</span>
                <button type="button" tabindex="-1" class="btn-accent btn-sm"
                        {{-- With options, only bring the option box into view so the buyer picks one; never add a pre-selected option for them. --}}
                        @click="document.querySelector('[data-buy-anchor]').scrollIntoView({ behavior: 'smooth', block: 'center' });
                                @if ($pv->isNotEmpty()) setTimeout(() => document.querySelector('[data-buy-anchor] select')?.focus({ preventScroll: true }), 450) @else setTimeout(() => document.querySelector('[data-buy-anchor] button.btn-accent')?.click(), 450) @endif">
                    <x-ui.icon name="cart" class="w-4 h-4" /> {{ $pv->isNotEmpty() ? 'Choose option' : 'Add to cart' }}
                </button>
            </div>
        </div>
    @endif
</x-storefront-layout>
