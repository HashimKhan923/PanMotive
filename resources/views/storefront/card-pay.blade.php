{{-- One Stripe Payment Element page for membership payments and "add a card". --}}
@extends('layouts.storefront')

@section('title', $title.' — '.config('app.name'))

@section('content')
<div class="container-x max-w-lg py-10 md:py-14">
    <div class="card p-6 sm:p-8">
        <h1 class="text-xl font-bold">{{ $title }}</h1>
        <p class="mt-1 text-sm text-muted">{{ $subtitle }}</p>

        <div id="payment-element" class="mt-6"></div>
        <button id="submit-payment" class="btn-accent mt-5 w-full !py-3.5 text-base">{{ $button }}</button>
        <p id="payment-message" class="mt-2 text-sm text-rose-500" role="alert"></p>
        <p class="mt-4 text-center text-xs text-muted"><x-ui.icon name="shield" class="mr-1 inline w-4 h-4" /> Secured by Stripe. {{ $note ?? '' }}</p>
    </div>
</div>

@push('scripts')
<script src="https://js.stripe.com/v3/" @nonce></script>
<script @nonce>
    (() => {
        const stripe = Stripe(@json(config('services.stripe.key')));
        const elements = stripe.elements({ clientSecret: @json($clientSecret), appearance: { theme: document.documentElement.classList.contains('dark') ? 'night' : 'stripe' } });
        elements.create('payment').mount('#payment-element');
        const btn = document.getElementById('submit-payment');

        btn.addEventListener('click', async () => {
            btn.disabled = true;
            const confirm = @json($mode) === 'setup' ? stripe.confirmSetup : stripe.confirmPayment;
            const { error } = await confirm({ elements, confirmParams: { return_url: @json($returnUrl) } });
            if (error) {
                document.getElementById('payment-message').textContent = error.message;
                btn.disabled = false;
            }
        });
    })();
</script>
@endpush
@endsection
