@extends('layouts.print')

@section('title', 'Receipt '.$order->order_number)

@section('content')
@php
    $money = fn ($v) => '$'.number_format((float) $v, 2);
    $placedAt = $order->placed_at ?? $order->created_at;
    $ship = $order->shipping_address ?? [];
    $bill = $order->billing_address ?: $ship;
    $line = fn (array $a) => collect([
        $a['name'] ?? null, $a['line1'] ?? null, $a['line2'] ?? null,
        trim(($a['city'] ?? '').(! empty($a['state']) ? ', '.$a['state'] : '').' '.($a['postal_code'] ?? '')),
        'United States',
    ])->filter();
    $paid = ! in_array($order->status->value, ['placed', 'cancelled'], true);
@endphp
<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold">Receipt</h1>
        <p class="mt-1 text-sm text-[#5E6672]">Order {{ $order->order_number }} · placed {{ $placedAt->format('F j, Y') }}</p>
    </div>
    <span class="rounded-full border px-3 py-1 text-xs font-semibold {{ $paid ? 'border-emerald-600 text-emerald-700' : 'border-[#D9DDE3] text-[#5E6672]' }}">
        {{ $paid ? 'Paid' : \App\Services\Shop\OrderDetail::headline($order) }}
    </span>
</div>

<div class="mt-6 grid gap-6 text-sm sm:grid-cols-2">
    <div>
        <p class="text-xs font-semibold uppercase tracking-wide text-[#5E6672]">Shipped to</p>
        @foreach ($line($ship) as $l)<p>{{ $l }}</p>@endforeach
    </div>
    <div>
        <p class="text-xs font-semibold uppercase tracking-wide text-[#5E6672]">Billed to</p>
        @foreach ($line($bill) as $l)<p>{{ $l }}</p>@endforeach
        <p class="mt-1 text-[#5E6672]">{{ \App\Support\OrderInsight::paymentMethod($order) }}</p>
    </div>
</div>

<table class="mt-8 w-full text-sm">
    <thead>
        <tr class="border-b border-[#D9DDE3] text-left text-xs uppercase tracking-wide text-[#5E6672]">
            <th class="py-2 font-semibold">Item</th>
            <th class="py-2 text-right font-semibold">Qty</th>
            <th class="py-2 text-right font-semibold">Price</th>
            <th class="py-2 text-right font-semibold">Total</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($order->items as $item)
            <tr class="border-b border-[#EEF0F3] align-top">
                <td class="py-3 pr-4">
                    <p class="font-medium">{{ $item->product_title }}</p>
                    <p class="text-xs text-[#5E6672]">
                        {{ collect([$item->variant_label, $item->product_sku ? 'SKU '.$item->product_sku : null, 'Sold by '.($item->seller?->sellerProfile?->business_name ?? 'Panmotive')])->filter()->implode(' · ') }}
                    </p>
                    @if (in_array($item->status->value, ['cancelled', 'refunded'], true))
                        <p class="text-xs font-semibold text-rose-600">{{ $item->status->buyerLabel() }}</p>
                    @endif
                </td>
                <td class="py-3 text-right">{{ $item->quantity }}</td>
                <td class="py-3 text-right">{{ $money($item->unit_price) }}</td>
                <td class="py-3 text-right">{{ $money($item->line_total) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<dl class="ml-auto mt-4 w-full max-w-xs space-y-1.5 text-sm">
    <div class="flex justify-between"><dt class="text-[#5E6672]">Items</dt><dd>{{ $money($order->subtotal) }}</dd></div>
    <div class="flex justify-between"><dt class="text-[#5E6672]">Shipping</dt><dd>{{ (float) $order->shipping_total > 0 ? $money($order->shipping_total) : 'Free' }}</dd></div>
    @if ((float) $order->discount_total > 0)<div class="flex justify-between"><dt class="text-[#5E6672]">Discounts</dt><dd>−{{ $money($order->discount_total) }}</dd></div>@endif
    @if ((float) $order->credits_used > 0)<div class="flex justify-between"><dt class="text-[#5E6672]">Wallet credit</dt><dd>−{{ $money($order->credits_used) }}</dd></div>@endif
    @if ((float) $order->tax_total > 0)<div class="flex justify-between"><dt class="text-[#5E6672]">Sales tax</dt><dd>{{ $money($order->tax_total) }}</dd></div>@endif
    <div class="flex justify-between border-t border-[#D9DDE3] pt-2 text-base font-bold"><dt>Total</dt><dd>{{ $money($order->total) }}</dd></div>
</dl>

<p class="mt-10 border-t border-[#EEF0F3] pt-4 text-xs text-[#5E6672]">
    Panmotive · panmotive.com · support@panmotive.com. Payment is held by Panmotive and released to each seller after delivery.
</p>
@endsection
