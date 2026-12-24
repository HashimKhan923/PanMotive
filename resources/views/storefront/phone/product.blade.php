{{-- The app's product screen (mobile/src/app/product/[slug].tsx). $d is App\Services\Shop\ProductDetail::detail() — the
     same data the app's /api/shop/v1/products/{slug} returns — and $rel the same rows as /related.
     Reviews and Q&A below this use the website's own components (shared with the desktop layout). --}}
@php
    $money = fn ($v) => '$' . number_format((float) $v, 2);
    $fmt = fn ($iso) => \Illuminate\Support\Carbon::parse($iso)->format('D, M j');
    $vehicle = app(\App\Services\GarageService::class)->current();
    $gallery = collect($d['gallery'])->values();
    $fits = $d['fits_garage'];
    $fitTone = $fits ? 'bg-success-bg border-transparent' : ($vehicle && $fits === false ? 'bg-warning-bg border-line' : 'bg-surface border-line');
    $state = [
        'id' => $d['id'], 'slug' => $d['slug'], 'title' => $d['title'],
        'price' => $d['price'], 'sale' => $d['sale_price'], 'stock' => $d['stock'],
        'variants' => $d['variants'], 'gallery' => $gallery->map(fn ($g) => ['id' => $g['id']])->all(),
        'alert' => $d['stock_alert'], 'signedIn' => auth()->check(), 'paused' => (bool) ($d['vacation']['paused'] ?? false),
        'login' => route('login'), 'cart' => route('cart.index'), 'share' => $d['share_url'],
    ];
    $hasRange = $d['price_range'] && count($d['variants']);
@endphp
<div class="md:hidden" x-data="paProduct(@js($state))" @scroll.window.passive="y = window.scrollY">
    {{-- Gallery: swipe full width, tap to open the photo viewer --}}
    <div class="pa-gallery">
        <div class="pa-gallery-track" x-ref="track" @scroll.passive="photo = Math.round($el.scrollLeft / $el.clientWidth)">
            @forelse ($gallery as $i => $g)
                <button type="button" class="pa-gallery-slide" @click="viewer = true; $nextTick(() => $refs.viewer.scrollLeft = {{ $i }} * $refs.viewer.clientWidth)" aria-label="Open photo {{ $i + 1 }} of {{ $gallery->count() }}">
                    <img src="{{ $g['large'] }}" alt="{{ $i === 0 ? $d['title'] : '' }}" @if ($i > 0) loading="lazy" @endif decoding="async">
                </button>
            @empty
                <div class="pa-gallery-slide grid place-items-center"><x-ui.icon name="image" class="h-10 w-10 text-muted" /></div>
            @endforelse
        </div>
        @if ($gallery->count() > 1)
            <div class="pa-dots" aria-hidden="true">
                @foreach ($gallery as $i => $g)<i :class="photo === {{ $i }} && 'on'"></i>@endforeach
            </div>
        @endif
    </div>

    {{-- Top bar over the photo: back, title once scrolled, save --}}
    <div class="pa-ptop" :style="`background: rgb(var(--c-bg) / ${Math.min(.96, Math.max(0, (y - innerWidth * .6) / (innerWidth * .25)))})`">
        <button type="button" class="pa-round" aria-label="Back"
                onclick="if (history.length > 1 && document.referrer.indexOf(location.host) !== -1) history.back(); else location.href = '{{ route('home') }}'">
            <x-ui.icon name="arrow-left" class="h-5 w-5" />
        </button>
        <p class="pa-small-s min-w-0 flex-1 truncate px-2" :style="`opacity: ${Math.min(1, Math.max(0, (y - innerWidth * .75) / (innerWidth * .2)))}`">{{ $d['title'] }}</p>
        <button type="button" class="pa-round" @click="$store.wishlist.toggle({{ $d['id'] }})" :aria-label="$store.wishlist.has({{ $d['id'] }}) ? 'Remove from saved' : 'Save for later'">
            <svg viewBox="0 0 24 24" class="h-5 w-5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                 :fill="$store.wishlist.has({{ $d['id'] }}) ? '#E51B2B' : 'none'" :stroke="$store.wishlist.has({{ $d['id'] }}) ? '#E51B2B' : '#fff'">
                <path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10Z"/>
            </svg>
        </button>
    </div>

    <div class="pa-psheet">
        @if ($d['fits_vehicle'])
            <p class="pa-tiny pa-muted">Fits {{ $d['fits_vehicle'] }}</p>
        @endif
        <h1 class="pa-h2 mt-1.5">{{ $d['title'] }}</h1>
        <div class="mt-2 flex flex-wrap items-center gap-2.5">
            @if ($d['seller'] && ($d['seller']['rating'] ?? 0) > 0)
                <span class="inline-flex items-center gap-1"><x-ui.icon name="star" class="h-3.5 w-3.5 fill-current text-fg" /><span class="pa-small-s">{{ number_format($d['seller']['rating'], 1) }}</span><span class="pa-small pa-muted">({{ $d['seller']['rating_count'] }})</span></span>
            @endif
            <span class="pa-small pa-muted capitalize">{{ str_replace('_', ' ', $d['condition']) }}</span>
            @if ($d['part_number'])<span class="pa-small pa-muted">Part #{{ $d['part_number'] }}</span>@endif
            @if ($d['oem_number'])<span class="pa-small pa-muted">OEM #{{ $d['oem_number'] }}</span>@endif
        </div>

        {{-- Price (follows the chosen option) --}}
        <div class="mt-4">
            @if ($hasRange)
                <p class="pa-price-lg" x-show="!variantId">{{ $money($d['price_range']['min']) }}@if ($d['price_range']['max'] > $d['price_range']['min']) – {{ $money($d['price_range']['max']) }}@endif</p>
            @endif
            <div class="flex flex-wrap items-baseline gap-2" @if ($hasRange) x-show="variantId" x-cloak @endif>
                <span class="pa-price-lg" x-text="money(sale ?? price)">{{ $money($d['sale_price'] ?? $d['price']) }}</span>
                <span class="pa-small pa-muted">{{ $d['basis'] }}</span>
                <template x-if="sale !== null && sale < price">
                    <span class="flex items-baseline gap-2">
                        <span class="pa-small pa-muted line-through" x-text="money(price)"></span>
                        <span class="rounded-full bg-[#E51B2B] px-2 py-0.5 text-[11px] font-semibold text-white" x-text="`−${Math.round((1 - sale / price) * 100)}%`"></span>
                    </span>
                </template>
            </div>
        </div>

        @if ($d['deal'])
            <div class="pa-pdeal"><span class="pa-small-s text-white">{{ $d['deal']['name'] }}</span><x-phone.countdown :ends-at="$d['deal']['ends_at']" /></div>
        @endif

        {{-- Fit check --}}
        <a href="{{ route('find-parts') }}" class="pa-pfit {{ $fitTone }}" aria-label="Check the vehicle fit">
            <span class="pa-pfit-icon {{ $fits ? 'bg-success text-bg' : 'bg-surface-2' }}"><x-ui.icon :name="$fits ? 'check' : 'vehicle'" class="h-[18px] w-[18px]" /></span>
            <span class="min-w-0 flex-1">
                <span class="pa-small-s block {{ $fits ? 'text-success' : ($vehicle && $fits === false ? 'text-warning' : '') }}">
                    {{ $fits ? 'Fits your ' . ($vehicle['label'] ?? 'vehicle') : ($vehicle && $fits === false ? 'Not listed for your ' . $vehicle['label'] : ($vehicle ? 'Fitment not listed' : 'Does it fit your vehicle?')) }}
                </span>
                <span class="pa-small pa-muted block">{{ $fits ? 'Covered by the Fit Guarantee.' : ($vehicle ? 'Check the fitment list below, or change vehicle.' : 'Add your vehicle to check.') }}</span>
            </span>
            <x-ui.icon name="chevron-right" class="h-[18px] w-[18px] text-muted" />
        </a>

        {{-- Stock, shipping, delivery --}}
        <div class="mt-3.5 grid gap-2">
            <div class="flex items-center gap-2">
                <span class="h-2 w-2 rounded-full" :style="`background: ${soldOut ? '#E51B2B' : '#18794E'}`"></span>
                <span class="pa-small-s" :class="soldOut ? 'text-error' : 'text-success'" x-text="soldOut ? 'Out of stock' : 'In stock'"></span>
                <span class="pa-small pa-muted" x-show="!soldOut && stock <= 5" x-text="`— only ${stock} left`"></span>
            </div>
            <div class="flex items-center gap-2">
                <x-ui.icon name="truck" class="h-4 w-4 text-muted" />
                <span class="pa-small pa-muted flex-1">Ships {{ $d['shipping']['handling_days'] <= 0 ? 'same day' : 'within ' . $d['shipping']['handling_days'] . ' business ' . ($d['shipping']['handling_days'] === 1 ? 'day' : 'days') }}@if ($d['shipping']['free']) · <span class="pa-small-s text-success">Free shipping</span>@endif</span>
            </div>
            <div class="flex items-center gap-2">
                <x-ui.icon name="clock" class="h-4 w-4 text-muted" />
                <span class="pa-small">Get it <span class="pa-small-s">{{ $fmt($d['shipping']['eta_from']) }} – {{ $fmt($d['shipping']['eta_to']) }}</span><span class="pa-muted"> (estimate)</span></span>
            </div>
            @if (count($d['shipping']['excluded_states']))
                <p class="pa-small pa-muted">Doesn't ship to: {{ implode(', ', $d['shipping']['excluded_states']) }}</p>
            @endif
            @if ($d['vacation'])
                <div class="flex items-start gap-2 rounded-xl bg-warning-bg p-2.5 text-warning">
                    <x-ui.icon name="clock" class="mt-0.5 h-4 w-4 shrink-0" />
                    <span class="pa-small flex-1">{{ $d['vacation']['message'] }}@if ($d['vacation']['until']) (back {{ $fmt($d['vacation']['until']) }})@endif{{ $d['vacation']['paused'] ? ' Not taking new orders until then.' : '' }}</span>
                </div>
            @endif
        </div>

        {{-- Options --}}
        @if (count($d['variants']))
            <div class="mt-5">
                <p class="pa-small-s">Option<span x-show="variant" x-text="variant ? `: ${variant.label}` : ''"></span></p>
                <div class="mt-2.5 flex flex-wrap gap-2">
                    @foreach ($d['variants'] as $v)
                        <button type="button" class="pa-vchip" :class="variantId === {{ $v['id'] }} && 'is-on'" @click="pick({{ $v['id'] }})"
                                :aria-pressed="variantId === {{ $v['id'] }}" @if (! $v['in_stock']) style="opacity: .5" @endif>
                            @if ($v['image'])<img src="{{ $v['image'] }}" alt="" class="h-[26px] w-[26px] rounded-md object-cover">@endif
                            <span class="pa-small-s {{ $v['in_stock'] ? '' : 'line-through' }}">{{ $v['label'] }}</span>
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Quantity --}}
        <div class="mt-5 flex items-center justify-between" x-show="!soldOut">
            <span class="pa-small-s">Quantity</span>
            <div class="flex items-center rounded-xl border border-line">
                <button type="button" class="pa-step h-10 w-10" @click="qty = Math.max(1, qty - 1)" aria-label="Fewer"><x-ui.icon name="minus" class="h-4 w-4" /></button>
                <span class="min-w-[28px] text-center text-[15px] font-bold" x-text="qty">1</span>
                <button type="button" class="pa-step h-10 w-10" @click="qty = Math.min(Math.max(1, Math.min(99, stock)), qty + 1)" aria-label="More"><x-ui.icon name="plus" class="h-4 w-4" /></button>
            </div>
        </div>

        @if (count($d['volume_discounts']))
            <div class="pa-box">
                <p class="pa-small-s">Buy more, save more</p>
                @foreach ($d['volume_discounts'] as $t)
                    <p class="pa-small pa-muted">{{ $t['min_quantity'] }}+ units: {{ $t['type'] === 'percentage' ? rtrim(rtrim(number_format($t['value'], 2), '0'), '.') . '% off' : $money($t['value']) . ' off each' }}</p>
                @endforeach
            </div>
        @endif

        {{-- Small actions --}}
        <div class="mt-5 flex gap-2">
            <button type="button" class="pa-saction" @click="$store.compare.toggle({{ $d['id'] }})">
                <x-ui.icon name="grid" class="h-[18px] w-[18px]" /><span x-text="$store.compare.has({{ $d['id'] }}) ? 'Comparing' : 'Compare'">Compare</span>
            </button>
            <button type="button" class="pa-saction" @click="sheet = 'ask'"><x-ui.icon name="message" class="h-[18px] w-[18px]" /><span>Ask seller</span></button>
            <button type="button" class="pa-saction" @click="share()"><x-ui.icon name="external" class="h-[18px] w-[18px]" /><span>Share</span></button>
            @if ($d['accepts_offers'])
                <button type="button" class="pa-saction" @click="sheet = 'offer'"><x-ui.icon name="tag" class="h-[18px] w-[18px]" /><span>Make offer</span></button>
            @endif
        </div>

        @if ($d['subscription'])
            <a href="{{ route('subscriptions.index') }}" class="pa-box flex-row items-center gap-2">
                <x-ui.icon name="refresh" class="h-5 w-5" />
                <span class="flex-1"><span class="pa-small-s block">Subscribe & Save {{ rtrim(rtrim(number_format($d['subscription']['pct'], 1), '0'), '.') }}%</span><span class="pa-small pa-muted block">Regular delivery. Skip or cancel anytime.</span></span>
                <x-ui.icon name="chevron-right" class="h-5 w-5 text-muted" />
            </a>
        @endif

        @if ($d['seller'])
            @php($s = $d['seller'])
            <a href="{{ route('sellers.show', $s['slug']) }}" class="pa-box flex-row items-center gap-2">
                @if (! empty($s['logo']))
                    <img src="{{ $s['logo'] }}" alt="" class="h-11 w-11 rounded-xl object-contain">
                @else
                    <span class="grid h-11 w-11 place-items-center rounded-xl bg-[#15191E]"><span class="pa-h3 text-white">{{ mb_strtoupper(mb_substr($s['name'], 0, 1)) }}</span></span>
                @endif
                <span class="min-w-0 flex-1">
                    <span class="pa-body-s block">{{ $s['name'] }}</span>
                    <span class="pa-small pa-muted block">{{ collect([$s['tier'] ?? null, ($s['rating'] ?? 0) > 0 ? number_format($s['rating'], 1) . '★ (' . $s['rating_count'] . ')' : null, $s['reply_time'] ?? null])->filter()->join(' · ') }}</span>
                </span>
                <x-ui.icon name="chevron-right" class="h-5 w-5 text-muted" />
            </a>
        @endif

        {{-- Other stores selling this part, best first (same box as the website's "Also sold by"). --}}
        @if (! empty($d['other_offers']))
            @php($offers = collect($d['other_offers']))
            <div class="pa-box gap-1" x-data="{ all: false }">
                <p class="pa-body-s">Also sold by {{ $offers->count() }} other {{ Str::plural('store', $offers->count()) }}</p>
                @foreach ($offers as $o)
                    <a href="{{ route('products.show', $o['slug']) }}" class="flex items-center gap-2 border-t border-line pt-2 first-of-type:border-0" @if ($loop->index >= 3) x-show="all" x-cloak @endif>
                        <span class="min-w-0 flex-1">
                            <span class="pa-small-s block">{{ $o['store'] }}@if ($o['rating_count']) <span class="pa-small pa-muted">· {{ number_format($o['rating'], 1) }}★</span>@endif</span>
                            <span class="pa-small pa-muted block">{{ collect([$o['paused'] ? 'Away' : ($o['in_stock'] ? 'In stock' : 'Out of stock'), $o['shipping'] <= 0 ? 'Free shipping' : '+$' . number_format($o['shipping'], 2) . ' shipping', $o['ships_from'] ? 'Ships from ' . $o['ships_from'] : null])->filter()->join(' · ') }}</span>
                        </span>
                        <span class="pa-body-s tabular-nums">${{ number_format($o['price'], 2) }}</span>
                        <x-ui.icon name="chevron-right" class="h-5 w-5 text-muted" />
                    </a>
                @endforeach
                @if ($offers->count() > 3)
                    <button type="button" x-show="!all" @click="all = true" class="pa-small-s pt-1 text-left text-accent">Show all {{ $offers->count() }}</button>
                @endif
            </div>
        @endif

        <div class="pa-box grid grid-cols-2 gap-y-2.5">
            @foreach ([['shield', 'Payment held until delivery'], ['sparkles', 'Cashback on delivery'], ['refresh', $d['returns']['window_days'] . '-day returns'], ['check', 'Verified seller']] as [$icon, $label])
                <span class="flex items-center gap-2"><x-ui.icon :name="$icon" class="h-4 w-4 shrink-0" /><span class="pa-small">{{ $label }}</span></span>
            @endforeach
        </div>
    </div>

    @if (count($d['bundles']))
        <div style="height: 24px"></div>
        <x-phone.section-title title="Bundle and save" />
        @foreach ($d['bundles'] as $b)
            <form method="POST" action="{{ route('cart.add-bundle', $b['id']) }}" class="pa-box mx-4">
                @csrf
                <p class="pa-body-s">{{ $b['title'] }}</p>
                <div class="mt-2.5 flex gap-2">
                    @foreach (array_slice($b['products'], 0, 4) as $x)
                        <img src="{{ $x['image'] }}" alt="" class="h-14 w-14 rounded-[10px] bg-surface-2 object-cover">
                    @endforeach
                </div>
                <div class="mt-2.5 flex items-center gap-2">
                    <span class="pa-price">{{ $money($b['price']) }}</span>
                    <span class="pa-small pa-muted line-through">{{ $money($b['full_price']) }}</span>
                    <span class="pa-small-s text-success">Save {{ $money($b['savings']) }}</span>
                    @if (collect($b['products'])->contains(fn ($x) => $x['has_variants']))
                        <span class="pa-small pa-muted ml-auto text-[11px]">Add each item to pick options</span>
                    @else
                        <button class="pa-btn-light ml-auto border border-line">Add</button>
                    @endif
                </div>
            </form>
        @endforeach
    @endif

    @if ($d['description_html'])
        <div style="height: 28px"></div>
        <x-phone.section-title title="Description" />
        <div class="pa-gutter"><x-ui.rich-text :content="$d['description_html']" class="pa-rich" /></div>
    @endif

    @if (count($d['attributes']))
        <div style="height: 24px"></div>
        <x-phone.section-title title="Specifications" />
        <div class="pa-table mx-4">
            @foreach ($d['attributes'] as $i => $a)
                <div class="pa-tr {{ $i % 2 ? 'bg-surface' : 'bg-surface-2' }}"><span class="pa-small pa-muted flex-1">{{ $a['name'] }}</span><span class="pa-small-s flex-[1.4]">{{ $a['value'] }}</span></div>
            @endforeach
        </div>
    @endif

    @if (count($d['fitments']))
        @php($fcount = count($d['fitments']))
        <div style="height: 24px"></div>
        <x-phone.section-title title="Vehicle fitment" :subtitle="$fcount . ' ' . ($fcount === 1 ? 'vehicle' : 'vehicles')" />
        <div class="mx-4" x-data="{ all: false }">
            <div class="pa-table">
                @foreach ($d['fitments'] as $i => $r)
                    <div class="pa-tr {{ $i % 2 ? 'bg-surface' : 'bg-surface-2' }}" @if ($i >= 8) x-show="all" x-cloak @endif>
                        <span class="pa-small-s w-12">{{ $r['year'] }}</span>
                        <span class="pa-small flex-1">{{ $r['make'] }} {{ $r['model'] }}{{ $r['trim'] ? ' ' . $r['trim'] : '' }}</span>
                        <span class="pa-small pa-muted flex-[.9] truncate text-right">{{ $r['engine'] ?? $r['position'] ?? '—' }}</span>
                    </div>
                @endforeach
            </div>
            @if ($fcount > 8)
                <button type="button" class="pa-btn pa-btn-ghost h-9 w-full text-[13px]" @click="all = !all" x-text="all ? 'Show less' : 'Show all {{ $fcount }}'">Show all {{ $fcount }}</button>
            @endif
        </div>
    @endif

    {{-- Ask seller / Make offer: the website's own forms, in the app's bottom sheet --}}
            <div class="pa-sheet-wrap md:hidden" x-show="sheet" x-cloak @keydown.escape.window="sheet = null">
            <div class="pa-sheet-backdrop" @click="sheet = null"></div>
            <div class="pa-sheet max-h-[88vh] overflow-y-auto px-4 pb-6">
                <span class="pa-sheet-grab"></span>
                <div x-show="sheet === 'ask'">
                    <p class="pa-h3 pb-2">Ask the seller</p>
                    @livewire('storefront.message-seller', ['product' => $product, 'open' => true], key('pmsg-' . $product->id))
                </div>
                @if ($d['accepts_offers'])
                    <div x-show="sheet === 'offer'">
                        <p class="pa-h3 pb-2">Make an offer</p>
                        @livewire('storefront.make-offer', ['product' => $product, 'open' => true], key('poffer-' . $product->id))
                    </div>
                @endif
            </div>
        </div>

    {{-- Photo viewer --}}
            <div class="pa-viewer md:hidden" x-show="viewer" x-cloak x-transition.opacity @keydown.escape.window="viewer = false">
            <div class="pa-viewer-track" x-ref="viewer" @scroll.passive="vphoto = Math.round($el.scrollLeft / $el.clientWidth)">
                @foreach ($gallery as $g)
                    <div class="pa-viewer-slide"><img src="{{ $g['large'] }}" alt="" loading="lazy"></div>
                @endforeach
            </div>
            <div class="pa-viewer-top">
                <span class="pa-small-s text-white" x-text="`${vphoto + 1} / {{ max(1, $gallery->count()) }}`"></span>
                <button type="button" class="pa-round bg-white/15" @click="viewer = false" aria-label="Close photos"><x-ui.icon name="x" class="h-5 w-5" /></button>
            </div>
        </div>

    {{-- Sticky buy bar --}}
    <div class="pa-buybar">
        <template x-if="soldOut || paused">
            <button type="button" class="pa-btn h-[46px] flex-1 gap-2" :class="paused || alert ? 'pa-btn-outline' : 'pa-btn-primary'" :disabled="paused || busy" @click="toggleAlert()">
                <x-ui.icon name="bell" class="h-4 w-4" />
                <span x-text="paused ? 'Seller is away' : (alert ? `We'll email you · Cancel` : `Email me when it's back`)"></span>
            </button>
        </template>
        <template x-if="!soldOut && !paused">
            <div class="flex flex-1 gap-2.5">
                <button type="button" class="pa-btn pa-btn-outline flex-1 gap-2" :disabled="busy" @click="add()"><x-ui.icon name="cart" class="h-4 w-4" /> Add to cart</button>
                <button type="button" class="pa-btn pa-btn-primary flex-[1.15]" :disabled="busy" @click="add(true)" x-text="`Buy now · ${money((sale ?? price) * qty)}`"></button>
            </div>
        </template>
    </div>
</div>
