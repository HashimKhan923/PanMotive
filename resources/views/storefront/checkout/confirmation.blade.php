<x-storefront-layout>
    <x-slot name="title">Order {{ $order->order_number }} — {{ config('app.name') }}</x-slot>

    @include('storefront.phone.confirmation')

    @php
        $order->loadMissing('items.product.media', 'items.seller.sellerProfile');
        $money = fn ($v) => '$'.number_format((float) $v, 2);
        $mine = auth()->id() && auth()->id() === $order->buyer_id;
        $email = $order->buyer?->email ?? $order->guest_email;
        $addr = $order->shipping_address ?? [];
        $unpaid = $order->status->value === 'placed';
        $count = (int) $order->items->sum('quantity');
        $rows = [
            ['Items ('.$count.')', $order->subtotal, true],
            ['Shipping', $order->shipping_total, true],
            ['Discounts', -$order->discount_total, false],
            ['Wallet credit', -$order->credits_used, false],
            ['Sales tax', $order->tax_total, false],
        ];
    @endphp
    <div class="container-x hidden max-w-5xl py-12 md:block" data-reveal>
        @if (session('success'))
            <p class="mb-4 rounded-xl bg-emerald-500/10 px-4 py-3 text-sm text-emerald-700 dark:text-emerald-400">{{ session('success') }}</p>
        @endif

        <div class="flex items-start gap-4">
            <span class="grid h-12 w-12 shrink-0 place-items-center rounded-full {{ $unpaid ? 'bg-amber-500/15 text-amber-600' : 'bg-emerald-500/15 text-emerald-600' }}">
                <x-ui.icon name="{{ $unpaid ? 'clock' : 'check' }}" class="h-6 w-6" />
            </span>
            <div>
                <h1 class="text-2xl font-bold sm:text-3xl">{{ $unpaid ? 'Your order is saved — payment is still processing' : 'Thanks, your order is placed' }}</h1>
                <p class="mt-1 text-sm text-muted">
                    Order <span class="font-semibold text-fg">{{ $order->order_number }}</span>
                    @if ($email) · We sent a receipt to <span class="font-medium text-fg">{{ $email }}</span>@endif
                </p>
            </div>
        </div>

        <div class="mt-8 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
            <div class="space-y-6">
                <section class="card p-6">
                    <h2 class="font-bold">What happens next</h2>
                    <ol class="mt-4 grid gap-4 sm:grid-cols-3">
                        @foreach ([
                            ['check', 'Sellers confirm', 'Each seller confirms your items, usually within a day.'],
                            ['truck', 'Items ship', 'You get an email with tracking as each package ships.'],
                            ['shield', 'Payment held until delivery', 'Sellers are paid only after your order arrives.'],
                        ] as $i => [$icon, $title, $body])
                            <li class="rounded-xl bg-surface-2 p-4">
                                <span class="grid h-8 w-8 place-items-center rounded-full bg-surface text-fg ring-1 ring-line"><x-ui.icon name="{{ $icon }}" class="h-4 w-4" /></span>
                                <p class="mt-3 text-sm font-semibold">{{ $i + 1 }}. {{ $title }}</p>
                                <p class="mt-0.5 text-xs text-muted">{{ $body }}</p>
                            </li>
                        @endforeach
                    </ol>
                </section>

                <section class="card overflow-hidden">
                    <h2 class="border-b border-line px-6 py-4 font-bold">Your items</h2>
                    <ul class="divide-y divide-line">
                        @foreach ($order->items as $item)
                            <li class="flex items-center gap-4 px-6 py-4">
                                <x-order-thumb :item="$item" size="h-16 w-16" class="rounded-xl" />
                                <div class="min-w-0 flex-1">
                                    <p class="line-clamp-2 font-medium">{{ $item->product_title }}</p>
                                    <p class="text-sm text-muted">
                                        {{ collect([$item->variant_label, 'Qty '.$item->quantity, $item->seller?->sellerProfile ? 'Sold by '.$item->seller->sellerProfile->business_name : null])->filter()->implode(' · ') }}
                                    </p>
                                    @if ($item->fit_confirmed && $item->fit_vehicle_label)
                                        <p class="mt-0.5 inline-flex items-center gap-1 text-xs font-medium text-emerald-700 dark:text-emerald-400"><x-ui.icon name="shield" class="h-3.5 w-3.5" /> Fit Guarantee: fits your {{ $item->fit_vehicle_label }}</p>
                                    @endif
                                </div>
                                <p class="font-semibold">{{ $money($item->line_total) }}</p>
                            </li>
                        @endforeach
                    </ul>
                </section>
            </div>

            <aside class="space-y-6">
                <section class="card p-6">
                    <h2 class="font-bold">Order summary</h2>
                    <dl class="mt-3 space-y-2 text-sm">
                        @foreach ($rows as [$label, $v, $always])
                            @if ($always || abs((float) $v) > 0)
                                <div class="flex justify-between gap-3">
                                    <dt class="text-muted">{{ $label }}</dt>
                                    <dd class="{{ $v < 0 ? 'text-emerald-700 dark:text-emerald-400' : '' }}">{{ $label === 'Shipping' && (float) $v == 0 ? 'Free' : ($v < 0 ? '−'.$money(-$v) : $money($v)) }}</dd>
                                </div>
                            @endif
                        @endforeach
                        <div class="flex justify-between gap-3 border-t border-line pt-3 text-base font-bold"><dt>Total</dt><dd>{{ $money($order->total) }}</dd></div>
                    </dl>
                </section>

                @if ($addr)
                    <section class="card p-6">
                        <h2 class="font-bold">Shipping to</h2>
                        <address class="mt-3 text-sm not-italic leading-relaxed">
                            <span class="font-medium">{{ $addr['name'] ?? '' }}</span><br>
                            {{ $addr['line1'] ?? '' }}<br>
                            @if (! empty($addr['line2'])){{ $addr['line2'] }}<br>@endif
                            {{ $addr['city'] ?? '' }}{{ ! empty($addr['state']) ? ', '.$addr['state'] : '' }} {{ $addr['postal_code'] ?? '' }}<br>
                            United States
                        </address>
                    </section>
                @endif

                <div class="flex flex-col gap-2">
                    @if ($mine)
                        <a href="{{ route('orders.show', $order) }}" class="btn-accent justify-center"><x-ui.icon name="truck" class="h-4 w-4" /> View and track this order</a>
                    @else
                        <a href="{{ route('track.form') }}" class="btn-accent justify-center"><x-ui.icon name="truck" class="h-4 w-4" /> Track this order</a>
                        <a href="{{ route('register') }}" class="btn-outline justify-center">Create an account to track orders easily</a>
                    @endif
                    <a href="{{ route('products.index') }}" class="btn-ghost justify-center">Keep shopping</a>
                </div>
            </aside>
        </div>
    </div>
</x-storefront-layout>
