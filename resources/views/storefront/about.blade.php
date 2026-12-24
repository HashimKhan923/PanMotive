@extends('layouts.storefront')
@section('title', 'About Panmotive')
@section('meta_description', 'Panmotive is a US marketplace for auto parts from independent sellers. Your payment is held until your part arrives, and parts listed for your vehicle are covered by the Fit Guarantee.')

@php($support = \App\Support\MailSettings::supportEmail())
@php($returnDays = (int) config('marketplace.returns.window_days', 30))

@section('content')
<div class="container-x max-w-4xl py-10 md:py-14">
    <div class="text-center" data-reveal>
        <span class="pill !bg-surface-2 !text-fg">About us</span>
        <h1 class="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">The right part, from people who <span class="text-accent">know parts</span></h1>
        <p class="mx-auto mt-4 max-w-2xl text-muted">Panmotive is a US marketplace for auto parts and accessories. Independent sellers list their parts here, and you buy with your vehicle in mind, your money protected, and real people behind every order.</p>
    </div>

    <div class="mt-10 grid gap-4 sm:grid-cols-3" data-reveal-group>
        @foreach ([
            ['vehicle', 'Made for your vehicle', 'Add your car once. We show which parts the seller listed for your exact year, make and model.'],
            ['shield', 'Your money is protected', 'We hold your payment until the part is delivered. Sellers are paid after that, not before.'],
            ['check', 'Fit Guarantee', 'If a part listed for your vehicle doesn’t fit, you get a full refund and free return shipping.'],
        ] as [$icon, $title, $text])
            <div class="card p-5">
                <x-ui.icon :name="$icon" class="h-6 w-6 text-accent" />
                <p class="mt-3 font-semibold">{{ $title }}</p>
                <p class="mt-1 text-sm text-muted">{{ $text }}</p>
            </div>
        @endforeach
    </div>

    <div class="mt-8 grid gap-4 md:grid-cols-2" data-reveal-group>
        <div class="card p-6">
            <h2 class="text-lg font-bold">What Panmotive is</h2>
            <p class="mt-3 text-sm leading-relaxed text-muted">We run the marketplace: the website, safe payments, shipping updates, returns and help when something goes wrong. The parts come from independent sellers, and every listing shows who you are buying from. Each store has its own page with its reviews, return window and where it ships from.</p>
        </div>
        <div class="card p-6">
            <h2 class="text-lg font-bold">How buying works</h2>
            <ol class="mt-3 list-decimal space-y-2 pl-5 text-sm text-muted">
                <li>Find your part by vehicle, part number or category.</li>
                <li>Pay at checkout. Your payment is held, not sent to the seller.</li>
                <li>The seller ships it, and you can follow the tracking on your order page.</li>
                <li>Once it arrives, the seller gets paid and you earn cashback in your wallet.</li>
            </ol>
        </div>
    </div>

    <div class="card mt-4 p-6 sm:p-8" data-reveal>
        <h2 class="text-lg font-bold">If something goes wrong</h2>
        <ul class="mt-4 space-y-3 text-sm">
            @foreach ([
                'Returns: send a part back within the return window on the listing (at least '.$returnDays.' days after delivery).',
                'Buyer protection: if a part never arrives, arrives damaged or isn’t as described, open a claim from your order. The seller has 72 hours to sort it out, then Panmotive steps in.',
                'Real help: chat with us or email us. Your order number is all we need.',
            ] as $line)
                <li class="flex items-start gap-3"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /><span>{{ $line }}</span></li>
            @endforeach
        </ul>
    </div>

    <div class="mt-4 grid gap-4 md:grid-cols-2" data-reveal-group>
        <div class="card p-6">
            <h2 class="text-lg font-bold">For sellers</h2>
            <p class="mt-3 text-sm leading-relaxed text-muted">Shops, parts specialists and dismantlers can open a store on Panmotive, list their catalog with vehicle fitment, and get paid after delivery.</p>
            @if (\App\Models\Banner::sellerSignupsOpen())
                <a href="{{ route('seller.onboarding.start') }}" class="btn-outline btn-sm mt-4">Become a seller</a>
            @else
                <p class="mt-4 text-sm text-muted">New seller sign-ups are closed for now.</p>
            @endif
        </div>
        <div class="card p-6">
            <h2 class="text-lg font-bold">Contact us</h2>
            <p class="mt-3 text-sm leading-relaxed text-muted">Questions about an order, a seller or the site? We’re happy to help.</p>
            <div class="mt-4 flex flex-wrap gap-2">
                <a href="{{ route('help') }}" class="btn-outline btn-sm">Help &amp; support chat</a>
                <a href="mailto:{{ $support }}" class="btn-outline btn-sm">{{ $support }}</a>
            </div>
        </div>
    </div>

    <div class="mt-10 flex flex-wrap justify-center gap-3" data-reveal>
        <a href="{{ route('products.index') }}" class="btn-accent">Shop parts</a>
        <a href="{{ route('fit-guarantee') }}" class="btn-outline">How the Fit Guarantee works</a>
    </div>
</div>
@endsection
