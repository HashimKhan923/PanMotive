@extends('layouts.storefront')
@section('title', 'Returns & shipping')
@section('meta_description', 'How shipping costs and returns work on Panmotive: US delivery, prices by weight, returns for at least '.(int) config('marketplace.returns.window_days', 30).' days after delivery, and when your refund arrives.')

@php
    $support = \App\Support\MailSettings::supportEmail();
    $days = (int) config('marketplace.returns.window_days', 30);
    $freeOver = (float) config('marketplace.loyalty_tiers.bronze.free_shipping_threshold', 75);
    $from = 0;
@endphp

@section('content')
<div class="container-x max-w-4xl py-10 md:py-14">
    <div class="text-center" data-reveal>
        <span class="pill !bg-surface-2 !text-fg">Policies</span>
        <h1 class="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">Returns &amp; <span class="text-accent">shipping</span></h1>
        <p class="mx-auto mt-4 max-w-2xl text-muted">Parts on Panmotive are sold and shipped by independent sellers. These rules apply to every order. A seller can offer you more, never less.</p>
    </div>

    <div class="card mt-10 p-6 sm:p-8" id="returns" data-reveal>
        <h2 class="text-lg font-bold">Returns</h2>
        <ul class="mt-4 space-y-3 text-sm">
            @foreach ([
                'You have at least '.$days.' days after delivery to ask for a return. Some sellers give longer; the listing shows it.',
                'Send the part back in the condition you got it, with everything that came with it.',
                'Changed your mind or ordered the wrong part? You pay the return shipping, unless the listing says returns are free.',
                'Listed for your vehicle but doesn’t fit? The Fit Guarantee covers it: a full refund for the part, and the seller pays the return shipping.',
                'Never arrived, damaged or not as described? Open a claim from your order. The seller has 72 hours to sort it out, then Panmotive steps in.',
            ] as $line)
                <li class="flex items-start gap-3"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /><span>{{ $line }}</span></li>
            @endforeach
        </ul>

        <h3 class="mt-8 font-semibold">How to return a part</h3>
        <ol class="mt-3 list-decimal space-y-2 pl-5 text-sm text-muted">
            <li>Open the order in <a href="{{ route('orders.index') }}" class="text-accent hover:underline">Your orders</a> and choose to return the item. Bought without an account? Email us with your order number.</li>
            <li>Tell us why. The seller reviews your request and you get an email with the answer.</li>
            <li>Send the part back once the return is approved.</li>
            <li>The seller confirms it arrived and your refund is sent.</li>
        </ol>
    </div>

    <div class="card mt-4 p-6 sm:p-8" id="refunds" data-reveal>
        <h2 class="text-lg font-bold">Refunds</h2>
        <ul class="mt-4 space-y-3 text-sm">
            @foreach ([
                'You get back what you paid for the part, including its sales tax.',
                'It goes back the way you paid: to your card, or to your Panmotive wallet for the part you paid with store credit.',
                'Card refunds usually show on your statement 5 to 10 business days after we send them. That depends on your bank.',
                'On a return, the original shipping cost isn’t refunded. If the seller cancels your whole order, you get the shipping back too.',
            ] as $line)
                <li class="flex items-start gap-3"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /><span>{{ $line }}</span></li>
            @endforeach
        </ul>
    </div>

    <div class="card mt-4 p-6 sm:p-8" id="shipping" data-reveal>
        <h2 class="text-lg font-bold">Shipping</h2>
        <ul class="mt-4 space-y-3 text-sm">
            @foreach ([
                'We deliver to addresses in the United States only.',
                'Every listing shows how soon the seller ships and the estimated delivery dates.',
                'You see the exact shipping cost before you pay. Parts from different sellers ship separately.',
                'When your part ships, you get the tracking number by email and on your order page.',
                'Some parts can’t be sent to every state, for example parts California doesn’t allow. Checkout tells you before you pay.',
            ] as $line)
                <li class="flex items-start gap-3"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /><span>{{ $line }}</span></li>
            @endforeach
        </ul>

        <h3 class="mt-8 font-semibold">Standard shipping cost</h3>
        <p class="mt-2 text-sm text-muted">Per seller, by total weight. Free when you spend ${{ number_format($freeOver, 0) }} or more with the same seller. A seller can set their own shipping price; the listing and checkout show the one you pay.</p>
        <div class="mt-4 overflow-hidden rounded-xl border border-line">
            <table class="w-full text-sm">
                <thead class="bg-surface-2 text-left text-xs text-muted"><tr><th class="px-4 py-2 font-medium">Weight</th><th class="px-4 py-2 text-right font-medium">Shipping</th></tr></thead>
                <tbody class="divide-y divide-line">
                    @foreach (\App\Services\Shipping\ShippingEstimateService::WEIGHT_BANDS as [$upTo, $price])
                        <tr>
                            <td class="px-4 py-2">{{ $upTo === null ? 'Over '.$from.' lb' : ($from === 0 ? 'Up to '.$upTo.' lb' : 'Over '.$from.' to '.$upTo.' lb') }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">${{ number_format($price, 2) }}</td>
                        </tr>
                        @php($from = $upTo)
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-10 flex flex-wrap justify-center gap-3" data-reveal>
        <a href="{{ route('contact') }}" class="btn-accent">Contact us</a>
        <a href="{{ route('fit-guarantee') }}" class="btn-outline">How the Fit Guarantee works</a>
    </div>
</div>
@endsection
