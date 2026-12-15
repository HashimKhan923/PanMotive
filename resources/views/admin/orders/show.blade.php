@extends('layouts.admin')

@section('title', $order->order_number)

@section('content')
@php
    use App\Enums\OrderStatus;
    $me = auth()->user();
    $address = is_array($order->shipping_address) ? $order->shipping_address : [];
    $placedAt = $order->placed_at ?? $order->created_at;
    $live = $order->items->reject(fn ($i) => in_array($i->status, [OrderStatus::Cancelled, OrderStatus::Refunded], true));
    $facts = [
        ['Order total', '$'.number_format((float) $order->total, 2), $order->items->sum('quantity').' '.\Illuminate\Support\Str::plural('item', (int) $order->items->sum('quantity')).' · '.$order->items->pluck('seller_id')->unique()->count().' '.\Illuminate\Support\Str::plural('seller', $order->items->pluck('seller_id')->unique()->count())],
        ['Panmotive commission', '$'.number_format((float) $live->sum('platform_fee_amount'), 2), 'on active lines'],
        ['Seller payouts', '$'.number_format((float) $live->sum('seller_payout_amount'), 2), $live->whereNotNull('payout_released_at')->count().' of '.$live->count().' paid out'],
        ['Buyer status', \App\Services\Shop\OrderDetail::headline($order), 'what the buyer sees'],
    ];
    $money = fn ($v) => '$'.number_format((float) $v, 2);
@endphp
<x-admin.header :title="'Order '.$order->order_number" :subtitle="'Placed '.$placedAt->format('M j, Y g:i A')" :back="route('admin.orders.index')">
    <x-admin.status :value="$order->status" :label="$order->status->label()" class="!text-xs" />
</x-admin.header>

<div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    @foreach ($facts as [$label, $value, $hint])
        <div class="rounded-xl border border-line bg-surface px-4 py-3">
            <p class="text-xs text-muted">{{ $label }}</p>
            <p class="mt-0.5 text-lg font-bold tabular-nums">{{ $value }}</p>
            <p class="text-xs text-muted">{{ $hint }}</p>
        </div>
    @endforeach
</div>

<div class="grid gap-4 xl:grid-cols-3">
    <div class="space-y-4 xl:col-span-2">
        @foreach ($order->items as $item)
            <x-admin.card>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <x-order-thumb :item="$item" size="h-16 w-16" class="rounded-xl" />
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($item->product && $me->can('catalog.manage'))
                                <a href="{{ route('admin.products.show', $item->product_id) }}" class="font-semibold hover:text-accent">{{ $item->product_title }}</a>
                            @else
                                <span class="font-semibold">{{ $item->product_title }}</span>
                            @endif
                            <x-admin.status :value="$item->status" :label="$item->status->label()" />
                            @if ($item->isLate())<x-admin.status value="escalated" label="Late to ship" />@endif
                        </div>
                        <p class="mt-1 text-xs text-muted">
                            {{ $item->variant_label ? $item->variant_label.' · ' : '' }}{{ $item->product_sku ? 'SKU '.$item->product_sku.' · ' : '' }}Qty {{ $item->quantity }} × {{ $money($item->unit_price) }} ·
                            @if ($item->seller?->sellerProfile && $me->can('sellers.approve'))
                                <a href="{{ route('admin.sellers.show', $item->seller->sellerProfile) }}" class="hover:text-accent">{{ $item->seller->sellerProfile->business_name }}</a>
                            @else
                                {{ $item->seller?->sellerProfile?->business_name ?? 'Unknown seller' }}
                            @endif
                        </p>
                        @if ($item->reseller_id)
                            <p class="mt-0.5 text-xs text-muted">Resold by {{ $item->reseller?->sellerProfile?->business_name ?? 'a reseller' }} (Supply Network, margin {{ $money($item->reseller_margin) }})</p>
                        @endif
                        @if ($item->tracking_number)
                            <p class="mt-1.5 flex flex-wrap items-center gap-x-1.5 text-xs">
                                <x-ui.icon name="truck" class="h-4 w-4 text-muted" /> {{ $item->carrier }} <span class="font-mono">{{ $item->tracking_number }}</span>
                                <x-copy-button :text="$item->tracking_number" label="Copy tracking number" class="!h-5 !w-5" />
                                @if ($item->trackingUrl())<a href="{{ $item->trackingUrl() }}" target="_blank" rel="noopener" class="font-medium hover:text-accent">Track ↗</a>@endif
                            </p>
                        @endif
                        <p class="mt-1 text-xs text-muted">
                            {{ collect([
                                $item->shipBy() && ! $item->shipped_at && in_array($item->status, [OrderStatus::Paid, OrderStatus::SellerAccepted], true) ? 'Ship by '.$item->shipBy()->format('M j') : null,
                                $item->shipped_at ? 'Shipped '.$item->shipped_at->format('M j') : null,
                                $item->delivered_at ? 'Delivered '.$item->delivered_at->format('M j') : null,
                                $item->fit_vehicle_label ? ($item->fit_confirmed ? 'Fit Guarantee: ' : 'For ').$item->fit_vehicle_label : null,
                            ])->filter()->implode(' · ') }}
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @can('disputes.resolve')
                            @if (in_array($item->status, OrderStatus::deliverable(), true))
                                <x-admin.action :url="route('admin.order-items.delivered', $item)" label="Mark delivered" size="xs" reason body="Use when the carrier never reported delivery. The seller payout starts." />
                            @endif
                        @endcan
                        @can('refunds.issue')
                            @if (in_array($item->status, OrderStatus::cancellable(), true) && ! $item->payout_released_at)
                                <x-admin.action :url="route('admin.order-items.cancel', $item)" label="Cancel line" size="xs" :title="'Cancel '.$item->product_title" confirm="Cancel line" body="The buyer is refunded and told, and the stock goes back." tone="danger">
                                    <div><label class="label">Reason</label><select name="reason" class="input text-sm" required>
                                        @foreach ($cancelReasons as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                                    </select></div>
                                    <div><label class="label">Note</label><input name="note" maxlength="500" class="input text-sm"></div>
                                </x-admin.action>
                            @endif
                            @if (! in_array($item->status, [OrderStatus::Refunded, OrderStatus::Cancelled, OrderStatus::Placed], true))
                                <x-admin.action :url="route('admin.order-items.refund', $item)" label="Refund" size="xs" tone="danger" reason confirm="Refund buyer" :title="'Refund $'.number_format($paidFor[$item->id], 2)"
                                                :body="$item->payout_released_at ? 'The seller was already paid, so that payout is pulled back from them first. This moves real money.' : 'The buyer gets back what they paid for this line, the same way they paid. This moves real money.'">
                                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="include_shipping" value="1" class="rounded text-accent focus:ring-accent"> Also refund the order's ${{ number_format((float) $order->shipping_total, 2) }} shipping</label>
                                </x-admin.action>
                            @endif
                        @endcan
                    </div>
                </div>

                @php($rmas = $item->returnRequests->sortByDesc('id'))
                @if ($rmas->isNotEmpty() || ($claims[$item->id] ?? collect())->isNotEmpty())
                    <div class="mt-3 flex flex-wrap gap-2 text-xs">
                        @foreach ($rmas as $rma)
                            <a href="{{ route('admin.returns.index') }}" class="rounded-lg border border-line px-2.5 py-1.5 hover:border-fg">Return {{ $rma->rma_number }} · <span class="capitalize">{{ $rma->status }}</span>{{ $rma->escalated_at ? ' · escalated' : '' }}</a>
                        @endforeach
                        @foreach ($claims[$item->id] ?? [] as $claim)
                            <a href="{{ route('admin.disputes.index') }}" class="rounded-lg border border-line px-2.5 py-1.5 hover:border-fg">Claim {{ $claim->claim_number }} · {{ str_replace('_', ' ', $claim->status) }}</a>
                        @endforeach
                    </div>
                @endif

                <dl class="mt-4 grid grid-cols-2 gap-3 border-t border-line/60 pt-3 text-sm sm:grid-cols-4">
                    <div><dt class="text-xs text-muted">Line total</dt><dd class="font-semibold tabular-nums">${{ number_format((float) $item->line_total, 2) }}</dd></div>
                    <div><dt class="text-xs text-muted">Commission ({{ rtrim(rtrim(number_format((float) $item->commission_rate, 2), '0'), '.') }}%)</dt><dd class="font-semibold tabular-nums">${{ number_format((float) $item->platform_fee_amount, 2) }}</dd></div>
                    <div><dt class="text-xs text-muted">Seller payout</dt><dd class="font-semibold tabular-nums">${{ number_format((float) $item->seller_payout_amount, 2) }}</dd></div>
                    <div><dt class="text-xs text-muted">Payout status</dt><dd class="font-semibold">{{ $item->payout_released_at ? 'Paid '.$item->payout_released_at->format('M j') : 'Not paid' }}</dd></div>
                </dl>
            </x-admin.card>
        @endforeach

        <x-admin.card title="History">
            @if ($timeline->isEmpty())
                <p class="text-sm text-muted">No history recorded yet.</p>
            @else
                <ol class="space-y-3 border-l border-line pl-4">
                    @foreach ($timeline as $event)
                        <li class="relative text-sm">
                            <span class="absolute -left-[21px] top-1.5 h-2 w-2 rounded-full bg-accent ring-4 ring-surface"></span>
                            @php($kind = $event->status instanceof \BackedEnum ? $event->status->value : $event->status)
                            <p class="font-medium">{{ match ($kind) { 'seller_note' => 'Store note'.($event->changedBy ? ' from '.$event->changedBy->name : ''), 'staff_note' => 'Staff note'.($event->changedBy ? ' from '.$event->changedBy->name : '').' (hidden from the seller)', default => \App\Enums\OrderStatus::tryFrom($kind)?->label() ?? ucfirst(str_replace('_', ' ', $kind)) } }}</p>
                            @if ($event->note)<p class="text-muted">{{ $event->note }}</p>@endif
                            <p class="text-xs text-muted">{{ $event->created_at->format('M j, Y g:i A') }}</p>
                        </li>
                    @endforeach
                </ol>
            @endif
            <form method="POST" action="{{ route('admin.orders.note', $order) }}" class="mt-4 flex flex-wrap gap-2 border-t border-line/60 pt-4">
                @csrf
                <select name="order_item_id" class="input h-9 !w-auto !py-0 text-sm" aria-label="Which item">
                    @foreach ($order->items as $item)<option value="{{ $item->id }}">{{ \Illuminate\Support\Str::limit($item->product_title, 30) }}</option>@endforeach
                </select>
                <input name="note" maxlength="1000" required placeholder="Add a staff note" aria-label="Staff note" class="input h-9 min-w-[200px] flex-1 !py-0 text-sm">
                <button class="btn-outline btn-sm">Add note</button>
            </form>
        </x-admin.card>
    </div>

    <div class="space-y-4">
        @if ($chargebacks->isNotEmpty())
            <x-admin.card title="Chargebacks" subtitle="The buyer disputed the card payment with their bank. Answer in the Stripe dashboard.">
                <div class="space-y-3 text-sm">
                    @foreach ($chargebacks as $cb)
                        <div class="rounded-lg border border-line p-3">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold">${{ number_format($cb->amount, 2) }} · {{ ucfirst(str_replace('_', ' ', (string) $cb->reason)) }}</span>
                                <x-admin.status :value="$cb->outcome === 'won' ? 'approved' : ($cb->outcome ? 'rejected' : 'escalated')" :label="$cb->outcome ? ucfirst($cb->outcome) : ucfirst(str_replace('_', ' ', $cb->status))" />
                            </div>
                            @if (! $cb->closed_at && $cb->evidence_due_by)
                                <p class="mt-1 text-xs text-muted">Evidence due {{ $cb->evidence_due_by->format('M j, Y') }}. Seller payouts for this order are on hold.</p>
                            @endif
                        </div>
                    @endforeach
                    @if ($chargebacks->contains('outcome', 'lost') && $me->can('refunds.issue'))
                        <form method="POST" action="{{ route('admin.orders.chargeback-release', $order) }}" onsubmit="return confirm('Release the held payouts? Panmotive covers the lost chargeback.')">
                            @csrf
                            <button class="btn-ghost w-full !py-2 text-xs">Release held payouts (Panmotive covers it)</button>
                        </form>
                        <p class="text-xs text-muted">Or take it back from the seller with a refund / payout reversal on the line.</p>
                    @endif
                </div>
            </x-admin.card>
        @endif
        <x-admin.card title="Order risk check" subtitle="From Panmotive's own checks at payment.">
            <x-order-risk :order="$order" :reasons="true" />
        </x-admin.card>

        <x-admin.card title="Payment">
            <dl class="space-y-2 text-sm tabular-nums">
                <div class="flex justify-between"><dt class="text-muted">Paid with</dt><dd>{{ \App\Support\OrderInsight::paymentMethod($order) }}</dd></div>
                <div class="flex justify-between"><dt class="text-muted">Items</dt><dd>{{ $money($order->subtotal) }}</dd></div>
                <div class="flex justify-between"><dt class="text-muted">Shipping</dt><dd>{{ (float) $order->shipping_total > 0 ? $money($order->shipping_total) : 'Free' }}</dd></div>
                @if ((float) $order->tax_total > 0)<div class="flex justify-between"><dt class="text-muted">Sales tax</dt><dd>{{ $money($order->tax_total) }}</dd></div>@endif
                @if ((float) $order->discount_total > 0)<div class="flex justify-between"><dt class="text-muted">Discount{{ $order->coupon_id ? ' (coupon)' : '' }}</dt><dd>−{{ $money($order->discount_total) }}</dd></div>@endif
                @if ((float) $order->credits_used > 0)<div class="flex justify-between"><dt class="text-muted">Store credit</dt><dd>−{{ $money($order->credits_used) }}</dd></div>@endif
                <div class="flex justify-between border-t border-line/60 pt-2 font-semibold"><dt>{{ $order->status === OrderStatus::Placed ? 'To pay by card (not paid yet)' : 'Paid by card' }}</dt><dd>${{ number_format((float) $order->total, 2) }}</dd></div>
            </dl>
            @if ($order->stripe_payment_intent_id)
                <p class="mt-3 truncate text-xs text-muted" title="{{ $order->stripe_payment_intent_id }}">Stripe {{ $order->stripe_payment_intent_id }}</p>
            @endif
        </x-admin.card>

        <x-admin.card title="Buyer">
            @if ($order->buyer)
                @can('users.view')
                    <a href="{{ route('admin.users.show', $order->buyer) }}" class="font-medium hover:text-accent">{{ $order->buyer->name }}</a>
                @else
                    <p class="font-medium">{{ $order->buyer->name }}</p>
                @endcan
                <p class="flex items-center gap-1 text-xs text-muted">{{ $order->buyer->email }} <x-copy-button :text="$order->buyer->email" label="Copy email" class="!h-5 !w-5" /></p>
                <p class="mt-1 text-xs text-muted">Customer since {{ $order->buyer->created_at->format('M Y') }} · {{ $buyerOrders }} {{ \Illuminate\Support\Str::plural('order', (int) $buyerOrders) }}</p>
            @else
                <p class="font-medium">{{ $order->guest_name ?? 'Guest' }}</p>
                @if ($order->guest_email)<p class="flex items-center gap-1 text-xs text-muted">{{ $order->guest_email }} <x-copy-button :text="$order->guest_email" label="Copy email" class="!h-5 !w-5" /></p>@endif
            @endif
        </x-admin.card>

        <x-admin.card title="Ship to">
            @if ($address)
                <x-slot:actions><x-copy-button :text="\App\Support\OrderInsight::addressText($address)" label="Copy address" /></x-slot:actions>
            @endif
            @if ($address)
                <address class="text-sm not-italic leading-relaxed">
                    <span class="font-medium">{{ $address['name'] ?? $order->contactName() }}</span><br>
                    {{ $address['line1'] ?? $address['address_line1'] ?? '' }}<br>
                    @if (! empty($address['line2'] ?? $address['address_line2'] ?? null)){{ $address['line2'] ?? $address['address_line2'] }}<br>@endif
                    {{ $address['city'] ?? '' }}{{ ! empty($address['state']) ? ', '.$address['state'] : '' }} {{ $address['postal_code'] ?? $address['zip'] ?? '' }}<br>
                    {{ in_array(strtoupper($address['country'] ?? 'US'), ['US', 'USA'], true) ? 'United States' : $address['country'] }}
                    @if (! empty($address['phone']))<br><span class="text-muted">{{ \App\Rules\UsPhone::display($address['phone']) }}</span>@endif
                </address>
            @else
                <p class="text-sm text-muted">No address on this order.</p>
            @endif
            @if ($maps = \App\Support\OrderInsight::mapsUrl($address))
                <a href="{{ $maps }}" target="_blank" rel="noopener noreferrer" class="mt-2 inline-flex items-center gap-1 text-xs font-medium hover:text-accent">Open in Maps <x-ui.icon name="external" class="w-4 h-4" /></a>
            @endif
        </x-admin.card>
    </div>
</div>
@endsection
