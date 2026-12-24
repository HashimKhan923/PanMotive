@extends('layouts.storefront')

@section('title', 'Checkout — ' . config('app.name'))

@section('content')
@unless ($lines->isEmpty())
    @include('storefront.phone.checkout', ['d' => $phone])
@endunless
<div class="container-x py-10 {{ $lines->isEmpty() ? '' : 'hidden md:block' }}" data-reveal>
    <h1 class="text-2xl font-bold sm:text-3xl">Checkout</h1>

    @if (session('status'))
        <p class="mt-4 rounded-xl bg-surface-2 px-4 py-3 text-sm text-fg">{{ session('status') }}</p>
    @endif

    @if ($lines->isEmpty())
        <div class="mt-8 card grid place-items-center p-16 text-center">
            <x-ui.icon name="cart" class="w-12 h-12 text-muted" />
            <p class="mt-3 font-semibold">Your cart is empty</p>
            <a href="{{ route('products.index') }}" class="btn-accent mt-4">Browse parts</a>
        </div>
    @else
        <div class="mt-8 grid gap-8 lg:grid-cols-[1fr_380px]">
            {{-- form --}}
            <form id="checkout-form" method="POST" action="{{ route('checkout.store') }}" class="space-y-5">
                @csrf

                @guest
                    <div class="card p-6">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h2 class="font-bold">Contact</h2>
                            <a href="{{ route('login', ['redirect' => url()->current()]) }}" class="text-xs font-medium text-accent hover:underline">Log in for faster checkout</a>
                        </div>
                        <div class="mt-4">
                            <x-auth.google-button label="Continue with Google" :redirect="url()->current()" />
                            <label for="co-email" class="label">Email <span class="text-rose-500" aria-hidden="true">*</span></label>
                            <input id="co-email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required class="input @error('email') !border-rose-500 @enderror" placeholder="you@example.com">
                            <p class="mt-1 text-xs text-muted">We'll send your receipt and tracking here. No account needed.</p>
                            @error('email') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                        </div>
                    </div>
                @endguest

                <div class="card p-6">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 class="font-bold">Shipping address</h2>
                        <p class="text-xs text-muted"><span class="text-rose-500">*</span> Required</p>
                    </div>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        @foreach (['name' => 'Full name', 'line1' => 'Address', 'line2' => 'Apt, suite (optional)', 'city' => 'City', 'state' => 'State', 'postal_code' => 'ZIP code', 'phone' => 'Phone number'] as $field => $label)
                            @php($required = $field !== 'line2')
                            <div class="{{ in_array($field, ['name', 'line1', 'line2']) ? 'sm:col-span-2' : '' }}">
                                <label for="co-{{ $field }}" class="label">{{ $label }} @if ($required)<span class="text-rose-500" aria-hidden="true">*</span>@endif</label>
                                <input id="co-{{ $field }}" name="{{ $field }}" value="{{ old($field, $start[$field] ?? null) }}"
                                       autocomplete="{{ ['name'=>'name','line1'=>'address-line1','line2'=>'address-line2','city'=>'address-level2','state'=>'address-level1','postal_code'=>'postal-code','phone'=>'tel'][$field] }}"
                                       @if ($field === 'phone') type="tel" inputmode="tel" placeholder="(555) 123-4567" maxlength="17" data-us-phone @endif
                                       @if ($field === 'postal_code') inputmode="numeric" maxlength="10" @endif
                                       @required($required)
                                       class="input @error($field) !border-rose-500 @enderror">
                                @if ($field === 'phone')<p class="mt-1 text-xs text-muted">A US number. Only used by the carrier and seller if there's a problem with delivery.</p>@endif
                                @error($field) <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                        <div>
                            <label for="co-country" class="label">Country <span class="text-rose-500" aria-hidden="true">*</span></label>
                            {{-- We only deliver inside the US, so the country is fixed. --}}
                            <input type="hidden" name="country" value="US">
                            <input id="co-country" value="United States" readonly aria-readonly="true" tabindex="-1" class="input cursor-not-allowed bg-surface-2 text-muted">
                            @error('country') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>

                @php($billingSame = old('billing_same', '1') === '1')
                <div class="card p-6" x-data="{ same: @js($billingSame) }">
                    <h2 class="font-bold">Billing address</h2>
                    <p class="mt-1 text-xs text-muted">The address linked to your card or payment method.</p>
                    <input type="hidden" name="billing_same" value="0">
                    <label class="mt-4 flex items-center gap-2 text-sm font-medium">
                        <input type="checkbox" name="billing_same" value="1" x-model="same" @checked($billingSame) class="rounded text-accent focus:ring-accent">
                        Same as shipping address
                    </label>

                    <div x-show="! same" x-cloak x-collapse class="mt-4 grid gap-4 sm:grid-cols-2">
                        @foreach (['name' => 'Full name', 'line1' => 'Address', 'line2' => 'Apt, suite (optional)', 'city' => 'City', 'state' => 'State', 'postal_code' => 'ZIP code'] as $field => $label)
                            @php($required = $field !== 'line2')
                            <div class="{{ in_array($field, ['name', 'line1', 'line2']) ? 'sm:col-span-2' : '' }}">
                                <label for="bill-{{ $field }}" class="label">{{ $label }} @if ($required)<span class="text-rose-500" aria-hidden="true">*</span>@endif</label>
                                <input id="bill-{{ $field }}" name="billing[{{ $field }}]" value="{{ old('billing.'.$field) }}"
                                       autocomplete="billing {{ ['name'=>'name','line1'=>'address-line1','line2'=>'address-line2','city'=>'address-level2','state'=>'address-level1','postal_code'=>'postal-code'][$field] }}"
                                       @if ($field === 'postal_code') inputmode="numeric" maxlength="10" @endif
                                       x-bind:disabled="same" @if ($required) x-bind:required="! same" @endif
                                       class="input @error('billing.'.$field) !border-rose-500 @enderror">
                                @error('billing.'.$field) <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                        {{-- Billing addresses are US only, like delivery. --}}
                        <div>
                            <label for="bill-country" class="label">Country <span class="text-rose-500" aria-hidden="true">*</span></label>
                            <input type="hidden" name="billing[country]" value="US" x-bind:disabled="same">
                            <input id="bill-country" value="United States" readonly aria-readonly="true" tabindex="-1" class="input cursor-not-allowed bg-surface-2 text-muted">
                            @error('billing.country') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>

                <button class="btn-accent w-full !py-3.5 text-base">Continue to payment <x-ui.icon name="arrow-right" class="w-4 h-4" /></button>
            </form>

            {{-- summary --}}
            <div class="space-y-4">
                @include('storefront.checkout.partials.fit-check')
                <div class="card p-6" x-data="{
                        ship: @js((float) $shipping),
                        base: @js(round($subtotal - $discount - $bundleSavings, 2)),
                        per: @js((object) $shipPer),
                        money(n) { return '$' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
                        choose(seller, speed) {
                            fetch(@js(route('checkout.speed')), { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                                body: JSON.stringify({ seller_id: seller, speed }) })
                                .then((r) => r.ok ? r.json() : Promise.reject(r))
                                .then((d) => { this.ship = d.shipping; (d.groups || []).forEach((g) => { this.per[g.seller_id] = g.shipping; }); });
                        },
                    }">
                    <h2 class="font-bold">Order summary</h2>

                    <div class="mt-4 space-y-4">
                        @foreach ($grouped as $group)
                            <div wire:key="cs-{{ $group['seller']?->id ?? $loop->index }}">
                                <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                                    Ships from {{ $group['seller']?->sellerProfile?->business_name ?? 'Verified seller' }}
                                </p>
                                <ul class="mt-2 space-y-2 text-sm">
                                    @foreach ($group['lines'] as $line)
                                        <li class="flex justify-between gap-3">
                                            <span class="text-muted">{{ $line['product']->title }} <span class="text-line">×</span> {{ $line['quantity'] }}
                                                @if ($fit['vehicle'])
                                                    @if (app(\App\Services\FitGuarantee::class)->covers($line['product']))
                                                        <span class="mt-0.5 flex items-center gap-1 text-xs font-medium text-emerald-600"><x-ui.icon name="check" class="h-3.5 w-3.5" /> Fits · Fit Guarantee</span>
                                                    @else
                                                        <span class="mt-0.5 flex items-center gap-1 text-xs font-medium text-amber-600"><x-ui.icon name="info" class="h-3.5 w-3.5" /> Fit not confirmed</span>
                                                    @endif
                                                @endif
                                            </span>
                                            <span class="font-medium">${{ number_format($line['line_total'], 2) }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                                @php($sid = $group['seller']?->id)
                                @php($opts = $shipOptions[$sid] ?? [])
                                @if (count($opts) > 1)
                                    {{-- Delivery speed for this store's parcel, like eBay and Etsy. --}}
                                    <fieldset class="mt-3 space-y-1.5">
                                        <legend class="text-xs font-semibold text-muted">Delivery</legend>
                                        @foreach ($opts as $o)
                                            <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm has-[:checked]:border-accent">
                                                <input type="radio" name="speed-{{ $sid }}" value="{{ $o['key'] }}" @checked(($shipSpeeds[$sid] ?? 'standard') === $o['key'])
                                                       @change="choose({{ $sid }}, '{{ $o['key'] }}')" class="text-accent focus:ring-accent">
                                                <span class="flex-1">{{ $o['label'] }} <span class="text-xs text-muted">· {{ $o['days'] }}</span></span>
                                                <span class="font-medium">{{ $o['price'] > 0 ? '$'.number_format($o['price'], 2) : 'Free' }}</span>
                                            </label>
                                        @endforeach
                                    </fieldset>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    <hr class="my-4 border-line">
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between"><dt class="text-muted">Subtotal</dt><dd>${{ number_format($subtotal, 2) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-muted">Shipping</dt><dd x-text="ship > 0 ? money(ship) : 'FREE'">{{ $shippingFree ? 'FREE' : '$' . number_format($shipping, 2) }}</dd></div>
                        @if ($discount > 0)
                            <div class="flex justify-between text-emerald-600"><dt>Coupon ({{ $couponCode }})</dt><dd>−${{ number_format($discount, 2) }}</dd></div>
                        @endif
                        @foreach ($bundlesApplied as $b)
                            <div class="flex justify-between text-emerald-600"><dt>Bundle: {{ $b['title'] }}</dt><dd>−${{ number_format($b['savings'], 2) }}</dd></div>
                        @endforeach
                        @if ($taxCollecting)
                            <div class="flex justify-between"><dt class="text-muted">Sales tax</dt><dd class="text-muted">Added on the next step</dd></div>
                        @endif
                        <div class="flex justify-between border-t border-line pt-2 text-base font-bold">
                            <dt>Estimated total</dt>
                            <dd x-text="money(Math.max(0, base + ship))">${{ number_format(max(0, $subtotal + $shipping - $discount - $bundleSavings), 2) }}</dd>
                        </div>
                    </dl>
                    <p class="mt-2 text-xs text-muted">Credits, if applied, are deducted on the payment step.</p>
                </div>

                <div class="card p-6">
                    <h3 class="text-sm font-semibold">Promo &amp; credits</h3>
                    <form method="POST" action="{{ route('checkout.apply-coupon') }}" class="mt-3 flex gap-2">
                        @csrf
                        <input name="code" value="{{ $couponCode }}" placeholder="Coupon code" class="input h-10 text-sm">
                        <button class="btn-brand btn-sm">Apply</button>
                    </form>
                    @error('coupon') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    @auth
                        <label class="mt-3 flex items-center gap-2 text-sm">
                            <input type="checkbox" name="use_credits" value="1" form="checkout-form" class="rounded text-accent focus:ring-accent">
                            Use credits (${{ number_format(auth()->user()->wallet_balance, 2) }} available · up to 50%)
                        </label>
                    @endauth
                </div>

                <p class="text-center text-xs text-muted"><x-ui.icon name="shield" class="mr-1 inline w-4 h-4" /> Card handled by Stripe. We never see your card number.</p>
            </div>
        </div>
    @endif
</div>
@endsection
