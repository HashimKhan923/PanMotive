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
