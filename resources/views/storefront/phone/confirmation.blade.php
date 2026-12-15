{{-- "Order placed!" = the app's (mobile/src/app/confirmation/[number].tsx). --}}
@php($paid = ! in_array($order->status->value, ['placed', 'cancelled'], true))
<div class="px-6 pb-10 pt-10 md:hidden">
    <div class="text-center">
        <span class="pa-tick"><x-ui.icon name="check" class="h-12 w-12" /></span>
        <h1 class="pa-h1 mt-5">Order placed!</h1>
        <p class="pa-body pa-muted mt-1.5">Thanks for shopping with Panmotive. {{ $paid ? "We've emailed your receipt." : "We'll email your receipt when the payment clears." }}</p>
    </div>
    <div class="pa-panel !mb-0 mt-7 grid gap-3">
        <div class="flex items-center justify-between gap-3"><span class="pa-small pa-muted">Order</span><span class="pa-body-s">{{ $order->order_number }}</span></div>
        <div class="flex items-center justify-between gap-3"><span class="pa-small pa-muted">Total</span><span class="pa-body-s">${{ number_format($order->total, 2) }}</span></div>
        <div class="flex items-center justify-between gap-3">
            <span class="pa-small pa-muted">Payment</span>
            <span class="pa-pill {{ $paid ? 'is-good' : '' }}">{{ $paid ? 'Paid' : 'Confirming…' }}</span>
        </div>
        <div class="flex items-center gap-2 rounded-xl bg-surface-2 p-2.5">
            <x-ui.icon name="shield" class="h-4 w-4 shrink-0" />
            <p class="pa-small flex-1">Your payment is held until you receive your parts. We'll notify you when they ship.</p>
        </div>
    </div>
    @php($order->loadMissing('items.product.media', 'items.seller.sellerProfile'))
    @php($ship = is_array($order->shipping_address) ? $order->shipping_address : [])
    <div class="pa-panel !mb-0 mt-4">
        <p class="pa-h3">What happens next</p>
        @foreach ([['check', 'Sellers confirm', 'Each seller confirms your items, usually within a day.'], ['truck', 'Items ship', 'You get an email with tracking as each package ships.'], ['shield', 'Payment held until delivery', 'Sellers are paid only after your order arrives.']] as $i => [$icon, $title, $body])
            <div class="mt-3 flex items-start gap-3">
                <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-surface-2"><x-ui.icon :name="$icon" class="h-4 w-4" /></span>
                <span><span class="pa-body-s block text-sm">{{ $i + 1 }}. {{ $title }}</span><span class="pa-small pa-muted block">{{ $body }}</span></span>
            </div>
        @endforeach
    </div>
    <div class="pa-panel !mb-0 mt-4">
        <p class="pa-h3">Your items</p>
        @foreach ($order->items as $item)
            <div class="flex items-center gap-3 py-2.5 {{ $loop->first ? '' : 'border-t border-line' }}">
                <x-order-thumb :item="$item" size="h-14 w-14" class="rounded-xl" />
                <span class="min-w-0 flex-1">
                    <span class="pa-body-s line-clamp-2 block text-sm">{{ $item->product_title }}</span>
                    <span class="pa-small pa-muted line-clamp-1 block">{{ collect([$item->variant_label, 'Qty '.$item->quantity, $item->seller?->sellerProfile ? 'Sold by '.$item->seller->sellerProfile->business_name : null])->filter()->implode(' · ') }}</span>
                    @if ($item->fit_confirmed && $item->fit_vehicle_label)<span class="pa-small line-clamp-1 block text-emerald-700 dark:text-emerald-400">Fit Guarantee: fits your {{ $item->fit_vehicle_label }}</span>@endif
                </span>
                <span class="pa-body-s text-sm">${{ number_format((float) $item->line_total, 2) }}</span>
            </div>
        @endforeach
    </div>
    <div class="pa-panel !mb-0 mt-4">
        <p class="pa-h3 mb-1.5">Summary</p>
        @foreach ([['Items', (float) $order->subtotal, true], ['Shipping', (float) $order->shipping_total, true], ['Tax', (float) $order->tax_total, false], ['Discounts', -(float) $order->discount_total, false], ['Wallet credit', -(float) $order->credits_used, false]] as [$k, $v, $always])
            @if ($always || $v != 0)
                <div class="flex justify-between py-0.5"><span class="pa-small pa-muted">{{ $k }}</span><span class="pa-small font-semibold {{ $v < 0 ? 'text-emerald-700 dark:text-emerald-400' : '' }}">{{ $k === 'Shipping' && $v == 0 ? 'Free' : ($v < 0 ? '−$'.number_format(-$v, 2) : '$'.number_format($v, 2)) }}</span></div>
            @endif
        @endforeach
        <div class="mt-1.5 flex justify-between"><span class="pa-body-s">Total</span><span class="pa-body-s">${{ number_format((float) $order->total, 2) }}</span></div>
    </div>
    @if (! empty($ship['line1']))
        <div class="pa-panel !mb-0 mt-4">
            <p class="pa-h3 mb-1.5">Shipping to</p>
            <p class="pa-small font-semibold">{{ $ship['name'] ?? '' }}</p>
            <p class="pa-small">{{ collect([$ship['line1'], $ship['line2'] ?? null])->filter()->implode(', ') }}</p>
            <p class="pa-small">{{ $ship['city'] ?? '' }}{{ ! empty($ship['state']) ? ', '.$ship['state'] : '' }} {{ $ship['postal_code'] ?? '' }}</p>
            <p class="pa-small">United States</p>
            @if (! empty($ship['phone']))<p class="pa-small pa-muted">{{ \App\Rules\UsPhone::display($ship['phone']) }}</p>@endif
        </div>
    @endif
    <div class="mt-5 grid gap-2.5">
        {{-- The order page needs the buyer's login; a guest tracks with the order number and email. --}}
        <a href="{{ auth()->id() && auth()->id() === $order->buyer_id ? route('orders.show', $order) : route('track.form') }}" class="pa-btn pa-btn-primary pa-btn-lg gap-2"><x-ui.icon name="truck" class="h-5 w-5" /> Track this order</a>
        <a href="{{ route('home') }}" class="pa-btn pa-btn-outline pa-btn-lg">Keep shopping</a>
        @guest
            <a href="{{ route('register') }}" class="pa-btn pa-btn-ghost">Create an account to track orders easily</a>
        @endguest
    </div>
</div>
@unless ($paid)
    {{-- The app re-checks until Stripe confirms; the phone page does the same, a few times. --}}
    <script @nonce>
        (() => {
            if (!window.matchMedia('(max-width: 767px)').matches) return;
            const k = 'pm-confirm-{{ $order->id }}';
            const n = Number(sessionStorage.getItem(k) || 0);
            if (n < 8) setTimeout(() => { sessionStorage.setItem(k, n + 1); location.reload(); }, 4000);
        })();
    </script>
@endunless
