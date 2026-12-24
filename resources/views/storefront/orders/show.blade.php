@extends('layouts.storefront')

@section('title', 'Order ' . $order->order_number . ' — ' . config('app.name'))

@section('content')
@include('storefront.phone.order', ['o' => $phone])
@php
    // $phone is OrderDetail::detail — the same data the app and the phone page use.
    $o = $phone;
    $t = $o['totals'];
    $money = fn ($v) => '$'.number_format((float) $v, 2);
    $models = $order->items->keyBy('id');
    $placedAt = $order->placed_at ?? $order->created_at;
    $count = (int) $order->items->sum('quantity');

    // When each step happened (shown under the stepper).
    $paidAt = $order->items->flatMap->statusHistory->where('status', 'paid')->min('created_at')
        ?? ($order->status->value !== 'placed' ? $placedAt : null);
    $shippedAt = $order->items->min('shipped_at');
    $deliveredAt = $o['progress'] >= 4 ? ($order->delivered_at ?? $order->items->max('delivered_at')) : null;
    $steps = [
        ['Ordered', $placedAt],
        ['Confirmed', $paidAt],
        ['Shipped', $shippedAt],
        ['Delivered', $deliveredAt],
    ];
    $cancelled = $o['status_label'] === 'Cancelled';

    // Items grouped by the store that ships them.
    $groups = collect($o['items'])->groupBy(fn ($it) => $it['seller']['slug'] ?? 'panmotive');

    $addr = $o['ship_to'] ?? [];
    $rows = [
        ['Items ('.$count.')', $t['subtotal'], true],
        ['Shipping', $t['shipping'], true],
        ['Discounts', -$t['discount'], false],
        ['Wallet credit', -$t['credits'], false],
        ['Sales tax', $t['tax'], false],
    ];
@endphp
<div class="hidden md:block">
<div class="container-x max-w-6xl py-10" data-reveal>
    <nav class="flex items-center gap-1.5 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('orders.index') }}" class="hover:text-fg">Your orders</a>
        <x-ui.icon name="chevron-right" class="h-4 w-4" />
        <span class="text-fg">{{ $order->order_number }}</span>
    </nav>

    <div class="mt-3 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold sm:text-3xl">Order {{ $order->order_number }}</h1>
            <p class="mt-1 text-sm text-muted">
                Placed {{ $placedAt->format('M j, Y') }} at {{ $placedAt->format('g:i A') }}
                · {{ $count }} {{ Str::plural('item', $count) }}
                · {{ $money($t['total']) }}
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('orders.receipt', $order) }}" target="_blank" class="btn-outline btn-sm"><x-ui.icon name="printer" class="h-4 w-4" /> Receipt</a>
            <a href="{{ route('help') }}" class="btn-outline btn-sm"><x-ui.icon name="help" class="h-4 w-4" /> Get help</a>
        </div>
    </div>

    @if (session('success') || session('status'))
        <p class="mt-5 rounded-xl bg-emerald-500/10 px-4 py-3 text-sm text-emerald-700 dark:text-emerald-400" role="status">{{ session('success') ?? session('status') }}</p>
    @endif
    @if ($errors->any())
        <p class="mt-5 rounded-xl bg-rose-500/10 px-4 py-3 text-sm text-rose-600" role="alert">{{ $errors->first() }}</p>
    @endif

    {{-- status + stepper --}}
    <section class="card mt-6 p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xl font-bold {{ $cancelled ? 'text-rose-600' : '' }}">{{ $o['status_label'] }}</p>
                <p class="mt-1 max-w-xl text-sm text-muted">{{ $o['status_note'] }}</p>
            </div>
            @if ($o['status'] === 'placed' && $o['pay_by'])
                <div class="text-right">
                    <a href="{{ route('orders.pay', $order) }}" class="btn-accent btn-sm">Pay {{ $money($t['total']) }} now</a>
                    <p class="mt-1.5 text-xs text-muted">Pay by {{ \Illuminate\Support\Carbon::parse($o['pay_by'])->format('M j, g:i A') }} or the order is cancelled.</p>
                </div>
            @endif
        </div>

        @unless ($cancelled)
            <ol class="mt-6 grid grid-cols-4">
                @foreach ($steps as $i => [$label, $when])
                    @php($done = $o['progress'] > $i)
                    <li class="relative">
                        @if ($i > 0)
                            <span class="absolute right-1/2 top-[13px] h-0.5 w-full {{ $done ? 'bg-accent' : 'bg-line' }}" aria-hidden="true"></span>
                        @endif
                        <span class="relative z-10 mx-auto grid h-7 w-7 place-items-center rounded-full {{ $done ? 'bg-accent text-white' : 'border-2 border-line bg-surface text-muted' }}">
                            @if ($done)<x-ui.icon name="check" class="h-4 w-4" />@else<span class="text-xs font-semibold">{{ $i + 1 }}</span>@endif
                        </span>
                        <p class="mt-2 text-center text-sm {{ $done ? 'font-semibold' : 'text-muted' }}">{{ $label }}</p>
                        <p class="text-center text-xs text-muted">{{ $done && $when ? \Illuminate\Support\Carbon::parse($when)->format('M j') : "\u{00A0}" }}</p>
                    </li>
                @endforeach
            </ol>
        @endunless
    </section>

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
        {{-- items, one card per store --}}
        <div class="space-y-6">
            @foreach ($groups as $items)
                @php($seller = $items->first()['seller'])
                <section class="card overflow-hidden">
                    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-line bg-surface-2/60 px-6 py-3.5">
                        <p class="text-sm">
                            <span class="text-muted">Sold and shipped by</span>
                            @if ($seller)
                                <a href="{{ route('sellers.show', $seller['slug']) }}" class="font-semibold hover:text-accent">{{ $seller['name'] }}</a>
                            @else
                                <span class="font-semibold">Panmotive</span>
                            @endif
                        </p>
                        @if ($items->first()['can']['message_seller'])
                            <form method="POST" action="{{ route('orders.contact-seller', $models[$items->first()['id']]) }}">
                                @csrf
                                <button class="inline-flex items-center gap-1.5 text-sm font-medium text-muted hover:text-fg"><x-ui.icon name="message" class="h-4 w-4" /> Message seller</button>
                            </form>
                        @endif
                    </header>

                    <ul class="divide-y divide-line">
                        @foreach ($items as $it)
                            @php($m = $models[$it['id']])
                            <li class="p-6">
                                <div class="flex gap-5">
                                    <a @if ($it['slug']) href="{{ route('products.show', $it['slug']) }}" @endif class="shrink-0">
                                        @if ($it['image'])
                                            <img src="{{ $it['image'] }}" alt="" loading="lazy" class="h-24 w-24 rounded-xl border border-line bg-surface-2 object-cover">
                                        @else
                                            <span class="grid h-24 w-24 place-items-center rounded-xl border border-line bg-surface-2 text-muted"><x-ui.icon name="image" class="h-7 w-7" /></span>
                                        @endif
                                    </a>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-start justify-between gap-4">
                                            <div class="min-w-0">
                                                <a @if ($it['slug']) href="{{ route('products.show', $it['slug']) }}" @endif class="font-semibold leading-snug hover:text-accent">{{ $it['title'] }}</a>
                                                @if ($it['variant'])<p class="mt-0.5 text-sm">{{ $it['variant'] }}</p>@endif
                                                <p class="mt-0.5 text-sm text-muted">Qty {{ $it['quantity'] }} × {{ $money($it['unit_price']) }}</p>
                                                @if (! empty($it['delivery']))
                                                    <p class="mt-0.5 text-xs font-medium text-muted">Delivery: {{ $it['delivery'] }}</p>
                                                @endif
                                                @if ($m->reseller_id)
                                                    <p class="mt-0.5 text-xs text-muted">Bought through {{ $m->reseller?->sellerProfile?->business_name ?? 'a Panmotive store' }}</p>
                                                @endif
                                                @if ($it['fit'])
                                                    <p class="mt-1.5 inline-flex items-center gap-1.5 text-xs font-medium {{ $it['fit']['guaranteed'] ? 'text-emerald-700 dark:text-emerald-400' : 'text-muted' }}">
                                                        <x-ui.icon name="{{ $it['fit']['guaranteed'] ? 'shield' : 'vehicle' }}" class="h-4 w-4" />
                                                        {{ $it['fit']['guaranteed'] ? 'Fit Guarantee: fits your '.$it['fit']['vehicle'] : 'For your '.$it['fit']['vehicle'] }}
                                                    </p>
                                                @endif
                                            </div>
                                            <div class="shrink-0 text-right">
                                                <p class="font-semibold">{{ $money($it['line_total']) }}</p>
                                                <span class="pill mt-1.5 whitespace-nowrap">{{ $it['status_label'] }}</span>
                                            </div>
                                        </div>

                                        @if ($it['tracking'])
                                            <div class="mt-4 flex flex-wrap items-center gap-3 rounded-xl bg-surface-2 px-4 py-3">
                                                <x-ui.icon name="truck" class="h-5 w-5 shrink-0 text-muted" />
                                                <div class="min-w-0 flex-1 text-sm">
                                                    <p class="font-medium">{{ $it['tracking']['carrier'] }} <span class="font-mono font-normal text-muted">{{ $it['tracking']['number'] }}</span></p>
                                                    <p class="text-xs text-muted">
                                                        Shipped {{ \Illuminate\Support\Carbon::parse($it['tracking']['shipped_at'] ?? $placedAt)->format('M j') }}
                                                        @if ($it['tracking']['delivered_at']) · Delivered {{ \Illuminate\Support\Carbon::parse($it['tracking']['delivered_at'])->format('M j') }} @endif
                                                    </p>
                                                </div>
                                                <x-copy-button :text="$it['tracking']['number']" label="Copy tracking number" />
                                                @if ($it['tracking']['url'])
                                                    <a href="{{ $it['tracking']['url'] }}" target="_blank" rel="noopener" class="btn-outline btn-sm">Track package <x-ui.icon name="external" class="h-4 w-4" /></a>
                                                @endif
                                            </div>
                                        @endif

                                        @if ($r = $it['return'])
                                            <div class="mt-4 rounded-xl border border-line p-4 text-sm">
                                                <div class="flex items-center justify-between gap-3">
                                                    <p class="font-semibold">Return {{ $r['rma'] }}</p>
                                                    <span class="pill capitalize">{{ $r['status'] }}</span>
                                                </div>
                                                <p class="mt-0.5 text-muted">{{ $r['reason'] }}{{ $r['resolution'] ? ': '.$r['resolution'] : '' }}</p>
                                                @if ($r['fit_guarantee'])
                                                    <p class="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-emerald-700 dark:text-emerald-400"><x-ui.icon name="shield" class="h-4 w-4" /> Covered by the Fit Guarantee: full refund, free return shipping.</p>
                                                @endif
                                                @if (! empty($r['label']) && in_array($r['status'], ['approved'], true))
                                                    <div class="mt-3 flex flex-wrap items-center gap-3 rounded-lg bg-surface-2 p-3">
                                                        <p class="min-w-0 flex-1 text-xs"><span class="font-semibold text-fg">Prepaid return label</span> · {{ $r['label']['carrier'] }} <span class="font-mono">{{ $r['label']['tracking'] }}</span><br>
                                                            {{ $r['label']['paid_by'] === 'buyer' ? $money($r['label']['cost']).' — taken off your refund' : 'Free — paid by the store' }}</p>
                                                        <a href="{{ $r['label']['url'] }}" target="_blank" rel="noopener" class="btn-accent btn-sm">Print label</a>
                                                    </div>
                                                @endif
                                                @if (count($r['events']))
                                                    <ol class="mt-2 space-y-1 border-t border-line pt-2 text-xs text-muted">
                                                        @foreach ($r['events'] as $e)
                                                            <li><span class="font-medium capitalize text-fg">{{ $e['event'] }}</span> · {{ ucfirst($e['by']) }} · {{ \Illuminate\Support\Carbon::parse($e['at'])->format('M j') }}@if ($e['note']) · {{ $e['note'] }}@endif</li>
                                                        @endforeach
                                                    </ol>
                                                @endif
                                                @if ($r['escalated'])
                                                    <p class="mt-2 text-xs font-medium">Escalated. A Panmotive specialist is reviewing.</p>
                                                @elseif ($r['can_escalate'])
                                                    <form method="POST" action="{{ route('orders.return.escalate', $r['id']) }}" class="mt-2">
                                                        @csrf
                                                        <button class="text-xs font-semibold underline underline-offset-2">Not resolving? Escalate to Panmotive</button>
                                                    </form>
                                                @endif
                                            </div>
                                        @endif

                                        @if ($it['claim'])
                                            <p class="mt-3 text-xs text-muted">Claim {{ $it['claim']['number'] }}: {{ $it['claim']['reason'] }} ({{ str_replace('_', ' ', $it['claim']['status']) }})</p>
                                        @endif

                                        {{-- what the buyer can do next --}}
                                        <div class="mt-4 flex flex-wrap items-center gap-2">
                                            @if ($it['can']['confirm_delivery'])
                                                <form method="POST" action="{{ route('orders.confirm-delivery', $m) }}">
                                                    @csrf
                                                    <button class="btn-accent btn-sm"><x-ui.icon name="check" class="h-4 w-4" /> Confirm delivery</button>
                                                </form>
                                            @endif
                                            @if ($it['can']['return'])
                                                <button type="button" onclick="document.getElementById('return-{{ $it['id'] }}').showModal()" class="btn-outline btn-sm">Return item</button>
                                            @endif
                                            @if ($it['can']['review'])
                                                <a href="{{ route('products.show', $it['slug']) }}#reviews" class="btn-outline btn-sm"><x-ui.icon name="star" class="h-4 w-4" /> Write a review</a>
                                            @endif
                                            @if ($it['product_id'] && $m->product?->status === 'active')
                                                <form method="POST" action="{{ route('cart.add') }}">
                                                    @csrf
                                                    <input type="hidden" name="product_id" value="{{ $it['product_id'] }}">
                                                    @if ($m->product_variant_id)<input type="hidden" name="product_variant_id" value="{{ $m->product_variant_id }}">@endif
                                                    <button class="btn-outline btn-sm"><x-ui.icon name="cart" class="h-4 w-4" /> Buy again</button>
                                                </form>
                                            @endif
                                            @if ($it['can']['claim'])
                                                <button type="button" onclick="document.getElementById('claim-{{ $it['id'] }}').showModal()" class="ml-auto text-xs font-medium text-muted hover:text-fg">Problem with this item?</button>
                                            @endif
                                        </div>
                                        @if ($it['can']['return'] && $it['return_deadline'])
                                            <p class="mt-1.5 text-xs text-muted">Returns open until {{ \Illuminate\Support\Carbon::parse($it['return_deadline'])->format('M j, Y') }}</p>
                                        @elseif (! $it['return'] && in_array($it['status'], ['delivered', 'payout_released'], true) && $m->returnDeadline())
                                            <p class="mt-1.5 text-xs text-muted">Return window closed {{ $m->returnDeadline()->format('M j, Y') }}</p>
                                        @endif

                                        @if (count($it['timeline']))
                                            <details class="group mt-4">
                                                <summary class="inline-flex cursor-pointer list-none items-center gap-1 text-xs font-semibold text-muted hover:text-fg">
                                                    Item history <x-ui.icon name="chevron-down" class="h-4 w-4 transition-transform group-open:rotate-180" />
                                                </summary>
                                                <ol class="mt-3 space-y-2.5 border-l border-line pl-4 text-sm">
                                                    @foreach (collect($it['timeline'])->reverse() as $s)
                                                        <li class="relative">
                                                            <span class="absolute -left-[21px] top-1.5 h-2 w-2 rounded-full bg-accent ring-4 ring-surface"></span>
                                                            <p class="font-medium">{{ $s['label'] }}</p>
                                                            <p class="text-xs text-muted">{{ \Illuminate\Support\Carbon::parse($s['at'])->format('M j, Y g:i A') }}{{ $s['note'] ? ' · '.$s['note'] : '' }}</p>
                                                        </li>
                                                    @endforeach
                                                </ol>
                                            </details>
                                        @endif
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>

        {{-- summary, payment, address --}}
        <aside class="space-y-6 lg:sticky lg:top-24">
            <section class="card p-6">
                <h2 class="font-bold">Order summary</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    @foreach ($rows as [$label, $v, $always])
                        @if ($always || abs($v) > 0)
                            <div class="flex justify-between gap-3">
                                <dt class="text-muted">{{ $label }}</dt>
                                <dd class="{{ $v < 0 ? 'text-emerald-700 dark:text-emerald-400' : '' }}">{{ $label === 'Shipping' && $v == 0 ? 'Free' : ($v < 0 ? '−'.$money(-$v) : $money($v)) }}</dd>
                            </div>
                        @endif
                    @endforeach
                    <div class="flex justify-between gap-3 border-t border-line pt-3 text-base font-bold">
                        <dt>Total</dt><dd>{{ $money($t['total']) }}</dd>
                    </div>
                </dl>
            </section>

            <section class="card p-6">
                <h2 class="font-bold">Payment</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-muted">Paid with</dt><dd class="text-right">{{ \App\Support\OrderInsight::paymentMethod($order) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">Status</dt><dd class="text-right font-medium">{{ $o['status'] === 'placed' ? 'Awaiting payment' : ($cancelled ? 'Refunded' : 'Paid') }}</dd></div>
                </dl>
                @unless ($o['status'] === 'placed' || $cancelled)
                    <p class="mt-3 flex items-start gap-2 rounded-xl bg-surface-2 p-3 text-xs text-muted">
                        <x-ui.icon name="shield" class="mt-px h-4 w-4 shrink-0 text-fg" />
                        Your payment is held by Panmotive and only released to the seller after delivery.
                    </p>
                @endunless
            </section>

            @if ($addr)
                <section class="card p-6">
                    <h2 class="font-bold">Shipping to</h2>
                    <address class="mt-3 text-sm not-italic leading-relaxed">
                        <span class="font-medium">{{ $addr['name'] ?? $order->contactName() }}</span><br>
                        {{ $addr['line1'] ?? '' }}<br>
                        @if (! empty($addr['line2'])){{ $addr['line2'] }}<br>@endif
                        {{ $addr['city'] ?? '' }}{{ ! empty($addr['state']) ? ', '.$addr['state'] : '' }} {{ $addr['postal_code'] ?? '' }}<br>
                        United States
                        @if (! empty($addr['phone']))<br><span class="text-muted">{{ \App\Rules\UsPhone::display($addr['phone']) }}</span>@endif
                    </address>
                </section>
            @endif

            <section class="card p-6">
                <h2 class="font-bold">Need help?</h2>
                <ul class="mt-3 space-y-2.5 text-sm">
                    <li><a href="{{ route('help') }}" class="flex items-center gap-2 hover:text-accent"><x-ui.icon name="message" class="h-4 w-4 text-muted" /> Chat with support</a></li>
                    <li><a href="{{ route('fit-guarantee') }}" class="flex items-center gap-2 hover:text-accent"><x-ui.icon name="shield" class="h-4 w-4 text-muted" /> How the Fit Guarantee works</a></li>
                    <li><a href="mailto:support@panmotive.com?subject={{ rawurlencode('Order '.$order->order_number) }}" class="flex items-center gap-2 hover:text-accent"><x-ui.icon name="mail" class="h-4 w-4 text-muted" /> Email support@panmotive.com</a></li>
                </ul>
            </section>
        </aside>
    </div>
</div>

{{-- return / claim forms --}}
@foreach ($o['items'] as $it)
    @php($m = $models[$it['id']])
    @if ($it['can']['return'])
        <dialog id="return-{{ $it['id'] }}" class="card w-full max-w-md p-6 backdrop:bg-black/50">
            <form method="POST" action="{{ route('orders.return', $m) }}" class="space-y-3">
                @csrf
                <h3 class="text-lg font-bold">Return this item</h3>
                <p class="text-sm text-muted">{{ $it['title'] }}</p>
                @if ($it['fit']['guaranteed'] ?? false)
                    <p class="flex items-start gap-1.5 rounded-lg bg-emerald-500/10 p-2.5 text-xs text-emerald-700 dark:text-emerald-400">
                        <x-ui.icon name="shield" class="mt-px h-4 w-4 shrink-0" />
                        <span>Listed as fitting your {{ $it['fit']['vehicle'] }}, so the <a href="{{ route('fit-guarantee') }}" class="font-semibold underline">Fit Guarantee</a> covers it: full refund and free return shipping if it doesn't fit.</span>
                    </p>
                @endif
                <label class="label" for="rr-reason-{{ $it['id'] }}">Reason</label>
                <select id="rr-reason-{{ $it['id'] }}" name="reason" class="input text-sm" required>
                    <option value="">Choose a reason…</option>
                    @foreach ($it['return_reasons'] as $reason)
                        <option>{{ $reason }}</option>
                    @endforeach
                </select>
                <textarea name="detail" rows="3" maxlength="1000" placeholder="Add any details (optional)" class="input text-sm"></textarea>
                <div class="flex gap-2">
                    <button class="btn-accent btn-sm flex-1">Submit return</button>
                    <button type="button" onclick="this.closest('dialog').close()" class="btn-outline btn-sm">Cancel</button>
                </div>
            </form>
        </dialog>
    @endif
    @if ($it['can']['claim'])
        <dialog id="claim-{{ $it['id'] }}" class="card w-full max-w-md p-6 backdrop:bg-black/50">
            <form method="POST" action="{{ route('orders.claim', $m) }}" class="space-y-3">
                @csrf
                <h3 class="text-lg font-bold">Buyer-protection claim</h3>
                <p class="text-sm text-muted">Use this when a return isn't the right fit: the item never arrived, isn't as described, or the seller isn't responding. The seller has 72 hours to respond before Panmotive steps in.</p>
                <label class="label" for="cl-reason-{{ $it['id'] }}">Reason</label>
                <select id="cl-reason-{{ $it['id'] }}" name="reason" class="input text-sm" required>
                    <option value="">Choose a reason…</option>
                    @foreach ($o['claim_reasons'] as $cr)
                        <option value="{{ $cr['key'] }}">{{ $cr['label'] }}</option>
                    @endforeach
                </select>
                <textarea name="detail" rows="3" maxlength="1000" placeholder="What happened?" class="input text-sm" required></textarea>
                <div class="flex gap-2">
                    <button class="btn-accent btn-sm flex-1">File claim</button>
                    <button type="button" onclick="this.closest('dialog').close()" class="btn-outline btn-sm">Cancel</button>
                </div>
            </form>
        </dialog>
    @endif
@endforeach
</div>
@endsection
