@extends('layouts.storefront')
@section('title', 'Contact us')
@section('meta_description', 'Contact Panmotive support by email or chat about an order, a return, a seller or finding the right part for your vehicle.')

@php($support = \App\Support\MailSettings::supportEmail())

@section('content')
<div class="container-x max-w-4xl py-10 md:py-14">
    <div class="text-center" data-reveal>
        <span class="pill !bg-surface-2 !text-fg">Support</span>
        <h1 class="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">Contact <span class="text-accent">Panmotive</span></h1>
        <p class="mx-auto mt-4 max-w-2xl text-muted">Have your order number ready if it’s about an order. It helps us answer faster.</p>
    </div>

    <div class="mt-10 grid gap-4 md:grid-cols-3" data-reveal-group>
        <div class="card flex flex-col p-6">
            <x-ui.icon name="mail" class="h-6 w-6 text-accent" />
            <h2 class="mt-3 font-semibold">Email us</h2>
            <p class="mt-1 flex-1 text-sm text-muted">For anything about an order, a return, a payment or your account.</p>
            <a href="mailto:{{ $support }}" class="btn-outline btn-sm mt-4 self-start">{{ $support }}</a>
        </div>
        <div class="card flex flex-col p-6">
            <x-ui.icon name="message" class="h-6 w-6 text-accent" />
            <h2 class="mt-3 font-semibold">Chat with us</h2>
            <p class="mt-1 flex-1 text-sm text-muted">Get an answer right away. Leave your email and a person can follow up.</p>
            <a href="{{ route('help') }}" class="btn-outline btn-sm mt-4 self-start">Open support chat</a>
        </div>
        <div class="card flex flex-col p-6">
            <x-ui.icon name="truck" class="h-6 w-6 text-accent" />
            <h2 class="mt-3 font-semibold">Ask the seller</h2>
            <p class="mt-1 flex-1 text-sm text-muted">Questions about a part you bought? Message the seller from your order. They know it best.</p>
            <a href="{{ route('orders.index') }}" class="btn-outline btn-sm mt-4 self-start">Your orders</a>
        </div>
    </div>

    <div class="card mt-4 p-6 sm:p-8" data-reveal>
        <h2 class="text-lg font-bold">Quick answers</h2>
        <ul class="mt-4 space-y-3 text-sm">
            <li><a href="{{ route('returns-shipping') }}#returns" class="font-medium text-accent hover:underline">How do I return a part?</a></li>
            <li><a href="{{ route('returns-shipping') }}#refunds" class="font-medium text-accent hover:underline">When do I get my refund?</a></li>
            <li><a href="{{ route('returns-shipping') }}#shipping" class="font-medium text-accent hover:underline">What does shipping cost?</a></li>
            <li><a href="{{ route('fit-guarantee') }}" class="font-medium text-accent hover:underline">What if the part doesn’t fit?</a></li>
        </ul>
    </div>
</div>
@endsection
