{{-- The app's Deals tab (mobile/src/app/(tabs)/deals.tsx): live pill, title, Deal of the day, then a 2-column
     grid that keeps loading. $cards / $dotdCard are ShopPresenter cards, the same data the app gets. --}}
@php($money = fn ($v) => '$' . number_format((float) $v, 2))
<div class="md:hidden">
    <div class="pa-gutter pt-3">
        <span class="pa-live"><span class="pa-live-dot"></span>LIVE DEALS</span>
        <h1 class="pa-h1 mt-2.5">Today's deals</h1>
        <p class="pa-small pa-muted mt-0.5">Prices drop while stock lasts. {{ $deals->total() }} parts on sale right now.</p>

        @if ($dotdCard && $deals->currentPage() === 1)
            @php($p = $dotdCard)
            <div class="pa-dotd">
                <a href="{{ route('products.show', $p['slug']) }}" class="absolute inset-0 z-[1]" aria-label="Deal of the day: {{ $p['title'] }}"></a>
                <span class="pa-dotd-cut" aria-hidden="true"></span>
                <div class="relative flex flex-1 flex-col justify-between p-[18px]">
                    <div>
                        <p class="pa-tiny text-white/85">Deal of the day</p>
                        <p class="pa-h3 mt-1.5 line-clamp-3 text-white">{{ $p['title'] }}</p>
                    </div>
                    <div>
                        <div class="flex flex-wrap items-baseline gap-2">
                            <span class="text-[24px] font-bold leading-[30px] tracking-[-0.5px] text-white">{{ $money($p['effective_price']) }}</span>
                            @if ($p['off_pct'] > 0)
                                <span class="pa-small text-white/75 line-through">{{ $money($p['price']) }}</span>
                                <span class="rounded-full bg-white px-2 py-0.5 text-[13px] font-semibold text-[#E51B2B]">−{{ $p['off_pct'] }}%</span>
                            @endif
                        </div>
                        @if ($p['deal_ends_at'])
                            <div class="mt-2"><x-phone.countdown :ends-at="$p['deal_ends_at']" /></div>
                        @endif
                        @if ($p['quick_add'])
                            <button type="button" class="pa-btn-light relative z-[2] mt-3" x-data @click="pmQuickAdd({{ $p['id'] }}, $el.closest('.pa-dotd'))">
                                <x-ui.icon name="cart" class="h-4 w-4" /> Grab this deal
                            </button>
                        @endif
                    </div>
                </div>
                <div class="pa-dotd-photo">
                    @if ($p['image_large'] ?? $p['image'])
                        <img src="{{ $p['image_large'] ?? $p['image'] }}" alt="" class="absolute inset-0 h-full w-full object-cover">
                    @else
                        <x-ui.icon name="image" class="h-8 w-8 text-white" />
                    @endif
                </div>
            </div>
        @endif

        <h2 class="pa-h3 mb-3 mt-6">All deals</h2>
    </div>

    @if (empty($cards))
        <div class="pa-empty">
            <span class="pa-empty-icon"><x-ui.icon name="tag" class="h-7 w-7" /></span>
            <p class="pa-h3 mt-4">No deals right now</p>
            <p class="pa-small pa-muted mt-1">Check back soon — sellers add new deals every day.</p>
        </div>
    @else
        <x-phone.grid :products="$cards" :next="$deals->nextPageUrl()" />
    @endif
</div>
