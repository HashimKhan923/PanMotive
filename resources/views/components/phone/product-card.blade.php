@props(['p'])
{{-- The app's product card (mobile/src/ui/ProductCard.tsx), for the phone layout. $p is the same card
     array the app gets (ShopPresenter::card), so price, deal, stock and "Fits …" always match the app. --}}
@php
    $money = fn ($v) => '$' . number_format((float) $v, 2);
    $onSale = $p['sale_price'] !== null && $p['sale_price'] < $p['price'];
    $meta = $p['fits_garage'] ? 'Fits your vehicle' : ($p['fits_vehicle'] ? 'Fits ' . $p['fits_vehicle'] : ($p['part_number'] ? 'Part no. ' . $p['part_number'] : ' '));
    $rating = (float) ($p['rating'] ?? 0);
@endphp
<div {{ $attributes->merge(['class' => 'pa-card']) }} data-tilt>
    <a href="{{ route('products.show', $p['slug']) }}" class="absolute inset-0 z-[1]" aria-label="{{ $p['title'] }}, {{ $money($p['effective_price']) }}"></a>
    <div class="pa-card-img">
        @if ($p['image'])
            <img src="{{ $p['image'] }}" alt="" loading="lazy" decoding="async">
        @else
            <span class="absolute inset-0 grid place-items-center pa-muted"><x-ui.icon name="image" class="h-8 w-8" /></span>
        @endif
        @if ($p['off_pct'] > 0)
            <span class="pa-off">−{{ $p['off_pct'] }}%</span>
        @endif
        <button type="button" x-data class="pa-heart" :class="$store.wishlist.has({{ $p['id'] }}) && 'is-saved'"
                @click.prevent.stop="$store.wishlist.toggle({{ $p['id'] }})"
                :aria-pressed="$store.wishlist.has({{ $p['id'] }})" aria-label="Save for later">
            <x-ui.icon name="heart" class="h-[18px] w-[18px]" ::class="$store.wishlist.has({{ $p['id'] }}) && 'fill-current'" />
        </button>
        @if (! $p['in_stock'] && ! $p['has_variants'])
            <span class="pa-soldout">Out of stock</span>
        @elseif ($p['stock'] > 0 && $p['stock'] <= 3 && ! $p['has_variants'])
            <span class="pa-low">Only {{ $p['stock'] }} left</span>
        @endif
    </div>
    <div class="pa-card-body">
        <div class="pa-meta {{ $p['fits_garage'] ? 'is-fit' : '' }}">
            @if ($p['fits_garage'])<x-ui.icon name="check" class="h-4 w-4 shrink-0" />@endif
            <span class="truncate">{{ $meta }}</span>
        </div>
        <p class="pa-title">{{ $p['title'] }}</p>
        <div class="pa-pricebox">
            <div class="pa-pricerow">
                <span class="pa-price">{{ $money($onSale ? $p['sale_price'] : $p['price']) }}</span>
                <span class="pa-small pa-muted truncate">{{ $p['basis'] }}</span>
            </div>
            <div class="pa-small pa-muted">@if ($onSale)<span class="pa-was">{{ $money($p['price']) }}</span>@else&nbsp;@endif</div>
        </div>
        <div class="pa-foot">
            @if ($rating > 0)
                <span class="pa-stars" role="img" aria-label="Rated {{ number_format($rating, 1) }} out of 5">
                    <span class="row">
                        @for ($i = 1; $i <= 5; $i++)
                            @php($fill = max(0, min(1, $rating - ($i - 1))) * 100)
                            <span class="relative inline-block h-[11px] w-[11px]">
                                <svg viewBox="0 0 24 24" class="absolute inset-0 h-[11px] w-[11px]" style="fill: rgb(var(--c-line))"><path d="M12 2.5l2.94 5.96 6.56.95-4.75 4.63 1.12 6.54L12 17.5l-5.87 3.08 1.12-6.54L2.5 9.41l6.56-.95L12 2.5z"/></svg>
                                <span class="absolute inset-y-0 left-0 overflow-hidden" style="width: {{ $fill }}%"><svg viewBox="0 0 24 24" class="h-[11px] w-[11px]" style="fill: rgb(var(--c-fg))"><path d="M12 2.5l2.94 5.96 6.56.95-4.75 4.63 1.12 6.54L12 17.5l-5.87 3.08 1.12-6.54L2.5 9.41l6.56-.95L12 2.5z"/></svg></span>
                            </span>
                        @endfor
                    </span>
                    @if ($p['rating_count'] !== null)<span class="pa-small pa-muted">({{ $p['rating_count'] }})</span>@endif
                </span>
            @else
                <span></span>
            @endif
            @if ($p['quick_add'])
                <button type="button" class="pa-add" aria-label="Add {{ $p['title'] }} to cart"
                        x-data="{ busy: false }" :disabled="busy"
                        @click.prevent.stop="busy = true; window.pmQuickAdd({{ $p['id'] }}, $el.closest('.pa-card')).finally(() => busy = false)">
                    <x-ui.icon name="plus" class="h-4 w-4" stroke-width="2.5" />
                </button>
            @endif
        </div>
    </div>
</div>
