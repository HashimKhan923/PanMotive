@extends('layouts.storefront')

@section('title', 'Payment — ' . config('app.name'))

@section('content')
<div class="container-x max-w-lg py-4 md:py-14">
    <div class="card p-6 sm:p-8">
        <h1 class="text-xl font-bold">Payment</h1>
        <p class="mt-1 text-sm text-muted">Order {{ $order->order_number }} · <span class="font-semibold text-fg">${{ number_format($order->total, 2) }}</span>@if ((float) $order->tax_total > 0) <span class="whitespace-nowrap">(includes ${{ number_format($order->tax_total, 2) }} sales tax)</span>@endif</p>

        <div id="payment-element" class="mt-6"></div>
        <button id="submit-payment" class="btn-accent mt-5 w-full !py-3.5 text-base">
            Pay ${{ number_format($order->total, 2) }}
        </button>
        <p id="payment-message" role="alert" class="mt-2 text-sm text-rose-500"></p>
        <p class="mt-4 text-center text-xs text-muted"><x-ui.icon name="shield" class="mr-1 inline w-4 h-4" /> Secured by Stripe</p>
    </div>
</div>

@push('scripts')
<script src="https://js.stripe.com/v3/" @nonce></script>
<script @nonce>
    const stripe = Stripe(@json(config('services.stripe.key')));
    const elements = stripe.elements({ clientSecret: @json($clientSecret), appearance: { theme: document.documentElement.classList.contains('dark') ? 'night' : 'stripe', variables: { colorPrimary: '#E51B2B', borderRadius: '12px' } } });
    const paymentElement = elements.create('payment');
    paymentElement.mount('#payment-element');

    document.getElementById('submit-payment').addEventListener('click', async () => {
        const btn = document.getElementById('submit-payment');
        btn.disabled = true; // one tap, one payment
        const { error } = await stripe.confirmPayment({
            elements,
            confirmParams: { return_url: @json(route('checkout.confirmation', $order->order_number)) },
        });
        if (error) { document.getElementById('payment-message').textContent = error.message; btn.disabled = false; }
    });
</script>
@endpush
@endsection
