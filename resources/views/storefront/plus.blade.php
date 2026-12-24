@extends('layouts.storefront')
@section('title', 'Panmotive Plus')

@section('content')
@include('storefront.phone.plus')
<div class="hidden md:block container-x max-w-3xl py-12">
    <div class="text-center" data-reveal>
        <span class="pill !bg-surface-2 !text-fg">Yearly membership</span>
        <h1 class="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">Panmotive <span class="text-accent">Plus</span></h1>
        <p class="mx-auto mt-3 max-w-xl text-muted">Extra cashback on every delivered order, for people who buy parts all year. Shipping is set by each seller.</p>
    </div>

    <div class="card mt-8 overflow-hidden" data-reveal>
        <div class="border-b border-line bg-surface-2 p-6 text-center">
            <p class="text-4xl font-bold">${{ number_format($price, 0) }}<span class="text-base font-medium text-muted">/year</span></p>
            <p class="mt-1 text-xs text-muted">Pay by card or Panmotive credit · {{ $termMonths }} months</p>
        </div>
        <div class="p-6">
            <ul class="space-y-3">
                @foreach ($perks as $perk)
                    <li class="flex items-start gap-3 text-sm">
                        <x-ui.icon name="check" class="mt-0.5 w-4 h-4 shrink-0 text-fg" />
                        <span>{{ $perk }}</span>
                    </li>
                @endforeach
            </ul>

            @if ($errors->has('plus'))
                <p class="mt-4 rounded-lg bg-rose-500/10 px-3 py-2 text-sm text-rose-600">{{ $errors->first('plus') }}</p>
            @endif

            <div class="mt-6">
                @auth
                    @if ($active)
                        <div class="rounded-xl bg-emerald-500/10 px-4 py-3 text-sm text-emerald-700 dark:text-emerald-400">
                            You're a member through <strong>{{ auth()->user()->plus_until->format('M j, Y') }}</strong>.
                            @if (auth()->user()->plus_auto_renew)
                                <form method="POST" action="{{ route('plus.cancel') }}" class="mt-2">
                                    @csrf
                                    <button class="text-xs font-semibold text-rose-500 hover:underline">Turn off auto-renew</button>
                                </form>
                            @else
                                <span class="block text-xs text-muted">Auto-renew is off.</span>
                            @endif
                            @if (auth()->user()->plus_auto_renew)
                                <span class="mt-1 block text-xs text-muted">
                                    Renews from your Panmotive credit, then
                                    {{ auth()->user()->pm_last_four ? 'your '.ucfirst(auth()->user()->pm_type ?? 'card').' ending '.auth()->user()->pm_last_four : 'a card on file' }}.
                                    <a href="{{ route('card.create') }}" class="font-semibold underline">{{ auth()->user()->pm_last_four ? 'Change card' : 'Add a card' }}</a>
                                </span>
                            @endif
                        </div>
                    @elseif (! \App\Services\Orders\CheckoutService::isOpen())
                        <p class="rounded-xl bg-surface-2 px-4 py-3 text-sm text-fg">Checkout is closed for now, so you can't join yet. Joining opens again with checkout.</p>
                    @else
                        <form method="POST" action="{{ route('plus.join') }}">
                            @csrf
                            <label class="mb-3 flex items-center gap-2 text-xs text-muted">
                                <input type="checkbox" name="auto_renew" value="1" checked class="rounded border-line text-accent focus:ring-accent">
                                Auto-renew each year (cancel anytime)
                            </label>
                            <button name="method" value="card" class="btn-accent w-full">Join Plus for ${{ number_format($price, 0) }}/year</button>
                            @if ($walletCovers)
                                <button name="method" value="wallet" class="btn-ghost mt-2 w-full">Pay with Panmotive credit (${{ number_format(auth()->user()->wallet_balance, 2) }} available)</button>
                            @endif
                        </form>
                    @endif
                @else
                    <a href="{{ route('login') }}" class="btn-accent w-full">Sign in to join</a>
                @endauth
            </div>
        </div>
    </div>

    <p class="mt-4 text-center text-xs text-muted">Membership fees are non-refundable. Shipping is set by each seller and is not included.</p>
</div>
@endsection
