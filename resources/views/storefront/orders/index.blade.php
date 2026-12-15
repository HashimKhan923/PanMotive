@extends('layouts.storefront')

@section('title', 'Your orders — ' . config('app.name'))

@section('content')
@include('storefront.phone.orders')
<div class="hidden md:block">
<div class="container-x max-w-5xl py-10" data-reveal>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold sm:text-3xl">Your orders</h1>
            <p class="mt-1 text-sm text-muted">Track packages, return items and buy parts again.</p>
        </div>
        <form method="GET" action="{{ route('orders.index') }}" class="relative w-full max-w-xs" role="search">
            @if ($filter !== 'all')<input type="hidden" name="filter" value="{{ $filter }}">@endif
            <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
            <input type="search" name="q" value="{{ $q }}" placeholder="Search by order number or part" aria-label="Search your orders" class="input !pl-9 text-sm">
        </form>
    </div>

    <nav class="mt-6 flex flex-wrap gap-2" aria-label="Filter orders">
        @foreach (['all' => 'All orders'] + collect(\App\Http\Controllers\Storefront\OrderController::FILTERS)->map(fn ($f) => $f[0])->all() as $key => $label)
            <a href="{{ route('orders.index', array_filter(['filter' => $key === 'all' ? null : $key, 'q' => $q ?: null])) }}"
               @class(['rounded-full border px-4 py-1.5 text-sm font-medium transition-colors', 'border-fg bg-fg text-bg' => $filter === $key, 'border-line text-muted hover:border-fg hover:text-fg' => $filter !== $key])
               @if ($filter === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="mt-6 space-y-5" data-reveal-group>
        @forelse ($orders as $order)
            @php
                $money = fn ($v) => '$'.number_format((float) $v, 2);
                $card = \App\Services\Shop\OrderDetail::card($order);
                $placedAt = $order->placed_at ?? $order->created_at;
                $shipName = $order->shipping_address['name'] ?? $order->contactName();
                $tracked = $order->items->first(fn ($i) => $i->tracking_number && $i->trackingUrl() && in_array($i->status->value, ['shipped', 'out_for_delivery'], true));
                $lines = $order->items->take(3);
            @endphp
            <article class="card overflow-hidden">
                <header class="grid grid-cols-2 gap-4 border-b border-line bg-surface-2/60 px-6 py-3.5 text-xs sm:grid-cols-[auto_auto_1fr_auto]">
                    <div><p class="uppercase tracking-wide text-muted">Order placed</p><p class="mt-0.5 text-sm font-medium">{{ $placedAt->format('M j, Y') }}</p></div>
                    <div><p class="uppercase tracking-wide text-muted">Total</p><p class="mt-0.5 text-sm font-medium">{{ $money($order->total) }}</p></div>
                    <div class="min-w-0"><p class="uppercase tracking-wide text-muted">Ship to</p><p class="mt-0.5 truncate text-sm font-medium">{{ $shipName ?: '—' }}</p></div>
                    <div class="sm:text-right">
                        <p class="uppercase tracking-wide text-muted">Order {{ $order->order_number }}</p>
                        <p class="mt-0.5 text-sm">
                            <a href="{{ route('orders.show', $order) }}" class="font-medium underline underline-offset-2 hover:text-accent">View details</a>
                            <span class="text-muted">·</span>
                            <a href="{{ route('orders.receipt', $order) }}" target="_blank" class="font-medium underline underline-offset-2 hover:text-accent">Receipt</a>
                        </p>
                    </div>
                </header>

                <div class="flex flex-wrap items-start justify-between gap-6 p-6">
                    <div class="min-w-0 flex-1">
                        <p @class(['text-lg font-bold', 'text-rose-600' => $card['status_label'] === 'Cancelled'])>{{ $card['status_label'] }}</p>
                        @unless (in_array($card['status_label'], ['Cancelled', 'Refunded'], true))
                            <div class="mt-2 h-1.5 max-w-xs overflow-hidden rounded-full bg-surface-2" aria-hidden="true">
                                <div class="h-full rounded-full bg-accent" style="width: {{ max(0, $card['progress'] - 1) / 3 * 100 }}%"></div>
                            </div>
                        @endunless

                        <ul class="mt-4 space-y-3">
                            @foreach ($lines as $item)
                                <li class="flex items-center gap-4">
                                    <x-order-thumb :item="$item" size="h-16 w-16" class="rounded-xl" />
                                    <div class="min-w-0">
                                        @if ($item->product?->slug)
                                            <a href="{{ route('products.show', $item->product->slug) }}" class="line-clamp-1 font-medium hover:text-accent">{{ $item->product_title }}</a>
                                        @else
                                            <p class="line-clamp-1 font-medium">{{ $item->product_title }}</p>
                                        @endif
                                        <p class="text-sm text-muted">
                                            Qty {{ $item->quantity }} · {{ $item->status->buyerLabel() }}
                                            @if ($item->seller?->sellerProfile) · {{ $item->seller->sellerProfile->business_name }} @endif
                                        </p>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        @if ($order->items->count() > 3)
                            <a href="{{ route('orders.show', $order) }}" class="mt-3 inline-block text-sm font-medium text-muted hover:text-fg">+ {{ $order->items->count() - 3 }} more {{ Str::plural('item', $order->items->count() - 3) }}</a>
                        @endif
                    </div>

                    <div class="flex w-full flex-col gap-2 sm:w-52">
                        @if ($order->status->value === 'placed')
                            <a href="{{ route('orders.pay', $order) }}" class="btn-accent btn-sm justify-center">Pay now</a>
                        @endif
                        @if ($tracked)
                            <a href="{{ $tracked->trackingUrl() }}" target="_blank" rel="noopener" class="btn-accent btn-sm justify-center"><x-ui.icon name="truck" class="h-4 w-4" /> Track package</a>
                        @endif
                        <a href="{{ route('orders.show', $order) }}" class="btn-outline btn-sm justify-center">View order</a>
                        @php $arrived = $order->items->filter(fn ($i) => in_array($i->status->value, ['delivered', 'payout_released'], true)); @endphp
                        @if ($arrived->isNotEmpty())
                            {{-- Only offer a return while one is still possible. --}}
                            <a href="{{ route('orders.show', $order) }}" class="btn-outline btn-sm justify-center">{{ $arrived->contains(fn ($i) => $i->isWithinReturnWindow()) ? 'Return or review' : 'Write a review' }}</a>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <div class="card grid place-items-center p-16 text-center">
                <x-ui.icon name="box" class="h-12 w-12 text-muted" />
                @if ($filter !== 'all' || $q !== '')
                    <p class="mt-3 font-semibold">No orders match</p>
                    <a href="{{ route('orders.index') }}" class="btn-outline mt-4">Show all orders</a>
                @else
                    <p class="mt-3 font-semibold">No orders yet</p>
                    <p class="mt-1 text-sm text-muted">Parts you buy will show up here.</p>
                    <a href="{{ route('products.index') }}" class="btn-accent mt-4">Start shopping</a>
                @endif
            </div>
        @endforelse
    </div>

    @if ($orders->hasPages())<div class="mt-6">{{ $orders->links() }}</div>@endif
</div>
</div>
@endsection
