{{-- The app's Cart tab (mobile/src/app/(tabs)/cart.tsx). $cart is App\Services\Shop\CartSummary — the same data the
     app's /api/shop/v1/cart returns. Lives inside the Livewire CartPage, so +/−, remove and Save for later
     update in place. Swipe a line left to remove it, like the app. --}}
@php
    $money = fn ($v) => '$' . number_format((float) $v, 2);
    $vehicle = app(\App\Services\GarageService::class)->current();
    $fit = $cart['fit'] ?? null;
    $target = (float) $cart['free_threshold'];
    $share = $cart['shipping_free'] || $target <= 0 ? 1 : min(1, $cart['subtotal'] / $target);
@endphp
<div class="md:hidden">
    <div class="pa-gutter pt-3">
        <h1 class="pa-h1">Your cart</h1>
        @if ($cart['count'] > 0)
            <p class="pa-small pa-muted">{{ $cart['count'] }} {{ $cart['count'] === 1 ? 'item' : 'items' }}</p>
        @endif
    </div>

    @if ($cart['count'] === 0)
        <div class="pa-empty">
            <span class="pa-empty-icon"><x-ui.icon name="cart" class="h-8 w-8" /></span>
            <p class="pa-h3 mt-4">Your cart is empty</p>
            <p class="pa-small pa-muted mt-1 max-w-[280px]">Find the right part for your vehicle and it'll show up here.</p>
            <a href="{{ route('products.index') }}" class="pa-btn pa-btn-primary mt-4">Browse parts</a>
        </div>
    @else
        @if ($target > 0 || $cart['shipping_free'])
            <div class="pa-free">
                <p class="pa-small-s">{{ $share >= 1 ? "You've got free shipping!" : "You're " . $money(max(0, $target - $cart['subtotal'])) . ' away from free shipping' }}</p>
                <div class="pa-track"><i style="width: {{ round($share * 100) }}%; background: {{ $share >= 1 ? '#18794E' : '#E51B2B' }}"></i></div>
            </div>
        @endif

        @if (! empty($fit['vehicle']) && ($fit['total'] ?? 0) > 0)
            @php($all = $fit['covered'] === $fit['total'])
            <div class="pa-fit {{ $all ? 'bg-success-bg text-success' : 'bg-surface-2' }}">
                <x-ui.icon :name="$all ? 'shield' : 'vehicle'" class="h-[18px] w-[18px] shrink-0" />
                <span class="pa-small flex-1">{{ $all ? "Everything fits your {$fit['vehicle']} — covered by the Fit Guarantee." : "{$fit['covered']} of {$fit['total']} items are listed for your {$fit['vehicle']}." }}</span>
            </div>
        @elseif (! $vehicle)
            <a href="{{ route('find-parts') }}" class="pa-fit bg-surface-2">
                <x-ui.icon name="vehicle" class="h-[18px] w-[18px] shrink-0" />
                <span class="pa-small flex-1">Add your vehicle to check everything fits.</span>
                <x-ui.icon name="chevron-right" class="h-4 w-4 text-muted" />
            </a>
        @endif

        @foreach ($cart['groups'] as $g)
            <div class="pa-cgroup" wire:key="pg-{{ $g['seller']['slug'] ?? $loop->index }}">
                <div class="flex items-center gap-2 p-3.5">
                    <x-ui.icon name="store" class="h-4 w-4 text-muted" />
                    <span class="pa-small-s flex-1">Sold by {{ $g['seller']['name'] ?? 'a verified seller' }}</span>
                    <span class="pa-small pa-muted">{{ $g['shipping'] > 0 ? 'Shipping ' . $money($g['shipping']) : 'Free shipping' }}</span>
                </div>
                @if (! empty($g['seller']['away']))
                    <p class="pa-small px-3.5 pb-2 text-warning">This seller is away and isn't taking orders right now.</p>
                @endif
                @foreach ($g['lines'] as $l)
                    @php($v = $l['variant_id'] ? ', ' . $l['variant_id'] : '')
                    <div class="relative overflow-hidden" wire:key="pl-{{ $l['product_id'] }}-{{ $l['variant_id'] ?? 0 }}"
                         x-data="{ x: 0, sx: null, sy: null, lock: null }"
                         @touchstart.passive="sx = $event.touches[0].clientX; sy = $event.touches[0].clientY; lock = null"
                         @touchmove.passive="if (sx === null) return; const dx = $event.touches[0].clientX - sx, dy = $event.touches[0].clientY - sy;
                             if (lock === null && (Math.abs(dx) > 15 || Math.abs(dy) > 10)) lock = Math.abs(dx) > Math.abs(dy) ? 'x' : 'y';
                             if (lock === 'x') x = Math.min(0, dx)"
                         @touchend="if (x < -110) { x = -500; $wire.remove({{ $l['product_id'] }}{{ $v }}) } else x = 0; sx = null">
                        <div class="pa-bin" :style="`opacity: ${Math.min(1, -x / 90)}`"><x-ui.icon name="trash" class="h-5 w-5 text-white" /></div>
                        <div class="pa-cline" :style="`transform: translateX(${x}px); transition: ${sx === null ? 'transform .24s cubic-bezier(.22,1,.36,1)' : 'none'}`">
                            <a href="{{ route('products.show', $l['slug']) }}" class="shrink-0">
                                @if ($l['image'])
                                    <img src="{{ $l['image'] }}" alt="" class="h-[76px] w-[76px] rounded-xl bg-surface-2 object-cover">
                                @else
                                    <span class="grid h-[76px] w-[76px] place-items-center rounded-xl bg-surface-2"><x-ui.icon name="image" class="h-6 w-6 text-muted" /></span>
                                @endif
                            </a>
                            <div class="min-w-0 flex-1">
                                <p class="pa-small-s line-clamp-2">{{ $l['title'] }}</p>
                                @if ($l['variant'])<p class="pa-small pa-muted">{{ $l['variant'] }}</p>@endif
                                <button type="button" wire:click="moveToWishlist({{ $l['product_id'] }}{{ $v }})" class="mt-1 inline-flex items-center gap-[5px] text-muted" aria-label="Save {{ $l['title'] }} for later">
                                    <x-ui.icon name="heart" class="h-3.5 w-3.5" /><span class="pa-small underline">Save for later</span>
                                </button>
                                <div class="mt-2 flex items-center justify-between">
                                    <div>
                                        <p class="pa-body-s">{{ $money($l['line_total']) }}</p>
                                        @if ($l['list_unit_price'] > $l['unit_price'])
                                            <p class="pa-small pa-muted text-[11px] line-through">{{ $money($l['list_unit_price'] * $l['quantity']) }}</p>
                                        @endif
                                    </div>
                                    <div class="pa-stepper">
                                        @if ($l['quantity'] <= 1)
                                            <button type="button" wire:click="remove({{ $l['product_id'] }}{{ $v }})" class="pa-step" aria-label="Remove"><x-ui.icon name="trash" class="h-4 w-4" /></button>
                                        @else
                                            <button type="button" wire:click="updateQuantity({{ $l['product_id'] }}, {{ $l['quantity'] - 1 }}{{ $v }})" class="pa-step" aria-label="Fewer"><x-ui.icon name="minus" class="h-4 w-4" /></button>
                                        @endif
                                        <span class="min-w-[22px] text-center font-bold">{{ $l['quantity'] }}</span>
                                        @if ($l['quantity'] >= $l['max'])
                                            <button type="button" x-data @click="window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Only {{ $l['max'] }} in stock', kind: 'info' } }))" class="pa-step" aria-label="More"><x-ui.icon name="plus" class="h-4 w-4" /></button>
                                        @else
                                            <button type="button" wire:click="updateQuantity({{ $l['product_id'] }}, {{ $l['quantity'] + 1 }}{{ $v }})" class="pa-step" aria-label="More"><x-ui.icon name="plus" class="h-4 w-4" /></button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach

        @if (! empty($cart['bundles']))
            <div class="pa-fit bg-success-bg text-success">
                <x-ui.icon name="sparkles" class="h-[18px] w-[18px] shrink-0" />
                <span class="pa-small flex-1">Bundle savings: {{ collect($cart['bundles'])->pluck('title')->join(', ') }} (−{{ $money($cart['bundle_savings']) }})</span>
            </div>
        @endif
        @if (! empty($cart['blocked']))
            <p class="pa-small px-4 pt-2.5 text-error">Can't ship to your state: {{ implode(', ', $cart['blocked']) }}</p>
        @endif

        <div style="height: 110px"></div>

        {{-- Floating summary above the tab bar --}}
        <div class="pa-summary">
            <div class="min-w-0 flex-1">
                <p class="pa-small pa-muted">Estimated total</p>
                <p class="text-[20px] font-bold leading-[26px]">{{ $money($cart['estimated_total']) }}</p>
                <p class="pa-small pa-muted text-[11px]">{{ $cart['shipping'] > 0 ? 'incl. ' . $money($cart['shipping']) . ' shipping' : 'Free shipping' }}{{ $cart['tax_note'] ? ' · tax at checkout' : '' }}</p>
            </div>
            @if (\App\Services\Orders\CheckoutService::isOpen())
                <a href="{{ route('checkout.index') }}" class="pa-btn pa-btn-primary h-[54px] gap-2">Checkout <x-ui.icon name="arrow-right" class="h-4 w-4" /></a>
            @else
                <span class="pa-btn pa-btn-primary h-[54px] gap-2 opacity-50" aria-disabled="true">Checkout closed</span>
            @endif
        </div>
    @endif
</div>
