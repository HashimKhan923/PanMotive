{{-- Phone checkout = the app's (mobile/src/app/checkout.tsx). $d is CartSummary, the same totals the app gets. --}}
@php
    $u = auth()->user();
    $val = fn ($k, $default = '') => (string) old($k, $default);
    $state = [
        'address' => [
            'name' => $val('name', $start['name'] ?? ''), 'line1' => $val('line1', $start['line1'] ?? ''), 'line2' => $val('line2', $start['line2'] ?? ''), 'city' => $val('city', $start['city'] ?? ''),
            'state' => $val('state', $start['state'] ?? ''), 'postal_code' => $val('postal_code', $start['postal_code'] ?? ''), 'phone' => $val('phone', $start['phone'] ?? ''), 'email' => $val('email', $u?->email),
        ],
        'errors' => (object) collect($errors->getMessages())->map(fn ($m) => $m[0])->all(),
        'cart' => $d,
        'coupon' => $d['coupon_discount'] > 0 ? $couponCode : null,
        'useCredits' => (bool) old('use_credits'),
        'returned' => old('line1') !== null,
        // Billing address: same as shipping unless the buyer unticks it (the desktop checkout's second card).
        'billing' => collect(['name', 'line1', 'line2', 'city', 'state', 'postal_code'])->mapWithKeys(fn ($k) => [$k => $val('billing.'.$k)])->all(),
        'billingSame' => (string) old('billing_same', '1') !== '0',
        'signedIn' => (bool) $u,
        'quoteUrl' => route('checkout.quote'),
        'speedUrl' => route('checkout.speed'),
        'couponUrl' => route('checkout.apply-coupon'),
    ];
    $fields = [
        ['name', 'Full name', 'col-span-12', 'autocomplete="name" maxlength="255"', true],
        ['line1', 'Street address', 'col-span-12', 'autocomplete="address-line1" maxlength="255"', true],
        ['line2', 'Apt, suite (optional)', 'col-span-12', 'autocomplete="address-line2" maxlength="255"', false],
        ['city', 'City', 'col-span-5', 'autocomplete="address-level2" maxlength="120"', true],
        ['state', 'State', 'col-span-3', 'autocomplete="address-level1" placeholder="TX" autocapitalize="characters" minlength="2"', true],
        ['postal_code', 'ZIP', 'col-span-4', 'autocomplete="postal-code" inputmode="numeric" maxlength="10"', true],
        ['phone', 'Phone (for the carrier)', 'col-span-12', 'type="tel" autocomplete="tel" inputmode="tel" maxlength="17" placeholder="(555) 123-4567" data-us-phone', true],
    ];
    if (! $u) {
        $fields[] = ['email', 'Email (for your receipt and tracking)', 'col-span-12', 'type="email" autocomplete="email" autocapitalize="none"', true];
    }
    $billingFields = collect($fields)->whereIn(0, ['name', 'line1', 'line2', 'city', 'state', 'postal_code']);
    $known = array_merge(array_column($fields, 0), $billingFields->map(fn ($f) => 'billing.'.$f[0])->all());
    $other = collect($errors->getMessages())->except($known)->flatten()->first();
@endphp
<form method="POST" action="{{ route('checkout.store') }}" class="pa-flow md:hidden" x-data="paCheckout(@js($state))" @submit="submit($event)">
    @csrf
    <input type="hidden" name="country" value="US">
    <input type="hidden" name="billing_same" value="1" :value="same ? 1 : 0">
    <input type="hidden" name="use_credits" :value="useCredits ? 1 : 0" value="0">

    @if (session('status'))
        <p class="pa-note pa-small" role="status">{{ session('status') }}</p>
    @endif
    @if ($other)
        <p class="pa-bad pa-small-s" role="alert">{{ $other }}</p>
    @endif

    @guest
        <div class="pa-panel flex items-center gap-2.5 !p-3">
            <x-ui.icon name="user" class="h-5 w-5 shrink-0" />
            <p class="pa-small flex-1">Checking out as a guest. Sign in to use your wallet and cashback.</p>
            <a href="{{ route('login', ['redirect' => url()->current()]) }}" class="pa-btn pa-btn-outline pa-btn-sm shrink-0">Sign in</a>
        </div>
    @endguest

    <section class="pa-panel">
        <h2 class="pa-panel-head"><x-ui.icon name="location" class="h-[18px] w-[18px]" /> Shipping address</h2>
        <div class="grid grid-cols-12 gap-2.5">
            @foreach ($fields as [$name, $label, $span, $attrs, $required])
                <div class="{{ $span }}">
                    <label for="pc-{{ $name }}" class="pa-label">{{ $label }}</label>
                    <input id="pc-{{ $name }}" name="{{ $name }}" x-model="a.{{ $name }}" {!! $attrs !!} @required($required)
                           @input="delete errors.{{ $name }}" class="pa-input" :class="errors.{{ $name }} && 'is-error'" :aria-invalid="!!errors.{{ $name }}">
                    <p class="pa-err" x-show="errors.{{ $name }}" x-cloak x-text="errors.{{ $name }}" role="alert"></p>
                </div>
            @endforeach
            <div class="col-span-12">
                <span class="pa-label">Country</span>
                <p class="pa-input flex items-center opacity-60">United States</p>
            </div>
        </div>
        <p class="pa-err !mt-2.5" x-show="(d.blocked || []).length" x-cloak role="alert">
            These can't be shipped to <span x-text="a.state"></span>: <span x-text="(d.blocked || []).join(', ')"></span>. Remove them or use another address.
        </p>
    </section>

    <section class="pa-panel">
        <h2 class="pa-panel-head !mb-1"><x-ui.icon name="dollar" class="h-[18px] w-[18px]" /> Billing address</h2>
        <p class="pa-small pa-muted mb-3">The address linked to your card or payment method.</p>
        <button type="button" class="pa-credit" role="checkbox" :aria-checked="same" :class="same && 'is-on'" @click="same = !same">
            <span class="pa-check"><x-ui.icon name="check" class="h-3.5 w-3.5" x-show="same" /></span>
            <span class="pa-small-s flex-1 text-left">Same as shipping address</span>
        </button>
        <div class="mt-3 grid grid-cols-12 gap-2.5" x-show="!same" x-cloak x-transition.opacity.duration.200ms>
            @foreach ($billingFields as [$name, $label, $span, $attrs, $required])
                <div class="{{ $span }}">
                    <label for="pb-{{ $name }}" class="pa-label">{{ $name === 'name' ? 'Name on card' : $label }}</label>
                    <input id="pb-{{ $name }}" name="billing[{{ $name }}]" x-model="b.{{ $name }}" {!! str_replace('autocomplete="', 'autocomplete="billing ', $attrs) !!} :disabled="same" @if ($required) :required="!same" @endif
                           @input="delete errors['billing.{{ $name }}']" class="pa-input" :class="errors['billing.{{ $name }}'] && 'is-error'" :aria-invalid="!!errors['billing.{{ $name }}']">
                    <p class="pa-err" x-show="errors['billing.{{ $name }}']" x-cloak x-text="errors['billing.{{ $name }}']" role="alert"></p>
                </div>
            @endforeach
            <div class="col-span-12">
                <span class="pa-label">Country</span>
                <p class="pa-input flex items-center opacity-60">United States</p>
                <input type="hidden" name="billing[country]" value="US" :disabled="same">
            </div>
        </div>
    </section>

    <section class="pa-panel">
        <h2 class="pa-panel-head"><x-ui.icon name="tag" class="h-[18px] w-[18px]" /> Discounts</h2>
        <div class="pa-good" x-show="applied" x-cloak>
            <x-ui.icon name="check" class="h-[18px] w-[18px] shrink-0" />
            <p class="pa-small-s flex-1"><span x-text="applied"></span> applied <span x-show="d.coupon_discount > 0" x-text="`(−${money(d.coupon_discount)})`"></span></p>
            <button type="button" @click="removeCoupon()" aria-label="Remove coupon" class="-m-2 p-2"><x-ui.icon name="x" class="h-[18px] w-[18px]" /></button>
        </div>
        <div class="flex gap-2.5" x-show="!applied">
            <input x-model="coupon" @keydown.enter.prevent="applyCoupon()" placeholder="Coupon code" aria-label="Coupon code" autocapitalize="characters" autocomplete="off" class="pa-input min-w-0 flex-1">
            <button type="button" class="pa-btn pa-btn-outline shrink-0 !h-12" @click="applyCoupon()" :disabled="busy">Apply</button>
        </div>
        @if ($u && $d['credits_available'] > 0)
            <button type="button" class="pa-credit mt-2.5" role="checkbox" :aria-checked="useCredits" :class="useCredits && 'is-on'" @click="useCredits = !useCredits">
                <span class="pa-check"><x-ui.icon name="check" class="h-3.5 w-3.5" x-show="useCredits" /></span>
                <span class="flex-1 text-left">
                    <span class="pa-small-s block">Use <span x-text="money(d.credits_available)"></span> wallet credit</span>
                    <span class="pa-small pa-muted block">Credit can pay up to half of the parts.</span>
                </span>
            </button>
        @endif
    </section>

    <section class="pa-panel" x-show="d.count > 0">
        <h2 class="pa-panel-head"><x-ui.icon name="package" class="h-[18px] w-[18px]" /> <span class="flex-1">Your items (<span x-text="d.count">{{ $d['count'] }}</span>)</span>
            <a href="{{ route('cart.index') }}" class="pa-small-s underline">Edit</a></h2>
        <template x-for="(g, gi) in (d.groups || [])" :key="gi">
            <div :class="gi > 0 && 'mt-2.5 border-t border-line pt-2.5'">
                <p class="mb-1.5 flex justify-between gap-3 pa-small pa-muted">
                    <span class="truncate">Sold by <b class="font-semibold text-fg" x-text="g.seller ? g.seller.name : 'Panmotive seller'"></b></span>
                    <span class="shrink-0" x-text="g.shipping > 0 ? `${money(g.shipping)} shipping` : 'Free shipping'"></span>
                </p>
                {{-- Delivery speed for this store's parcel (only when the store offers faster ones). --}}
                <div class="mb-2 space-y-1.5" x-show="(g.speed_options || []).length > 1" role="radiogroup" :aria-label="`Delivery from ${g.seller ? g.seller.name : 'this store'}`">
                    <template x-for="o in (g.speed_options || [])" :key="o.key">
                        <button type="button" role="radio" :aria-checked="g.speed === o.key" @click="setSpeed(g.seller_id, o.key)"
                                class="flex w-full items-center gap-2 rounded-[10px] border px-3 py-2 text-left" :class="g.speed === o.key ? 'border-accent' : 'border-line'">
                            <span class="pa-small-s flex-1"><span x-text="o.label"></span> <span class="pa-muted font-normal" x-text="'· ' + o.days"></span></span>
                            <span class="pa-small-s" x-text="o.price > 0 ? money(o.price) : 'Free'"></span>
                        </button>
                    </template>
                </div>
                <template x-for="l in g.lines" :key="`${l.product_id}-${l.variant_id || 0}`">
                    <div class="flex items-center gap-2.5 py-1">
                        <img :src="l.image" x-show="l.image" alt="" class="h-11 w-11 shrink-0 rounded-[10px] bg-surface-2 object-cover">
                        <span x-show="!l.image" class="grid h-11 w-11 shrink-0 place-items-center rounded-[10px] bg-surface-2 pa-muted"><x-ui.icon name="package" class="h-[18px] w-[18px]" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="pa-small line-clamp-2 block" x-text="l.title"></span>
                            <span class="pa-muted block text-xs" x-text="[l.variant, `Qty ${l.quantity} × ${money(l.unit_price)}`].filter(Boolean).join(' · ')"></span>
                        </span>
                        <span class="pa-small-s" x-text="money(l.line_total)"></span>
                    </div>
                </template>
            </div>
        </template>
    </section>

    <section class="pa-panel">
        <h2 class="pa-panel-head"><x-ui.icon name="list" class="h-[18px] w-[18px]" /> Summary</h2>
        <dl class="pa-small">
            <div class="pa-sum"><dt>Items (<span x-text="d.count">{{ $d['count'] }}</span>)</dt><dd x-text="money(d.subtotal)">${{ number_format($d['subtotal'], 2) }}</dd></div>
            <div class="pa-sum"><dt>Shipping</dt><dd x-text="d.shipping ? money(d.shipping) : 'Free'"></dd></div>
            <div class="pa-sum is-good" x-show="discount > 0" x-cloak><dt>Discounts</dt><dd x-text="`−${money(discount)}`"></dd></div>
            <div class="pa-sum is-good" x-show="credits > 0" x-cloak><dt>Wallet credit</dt><dd x-text="`−${money(credits)}`"></dd></div>
            @if ($d['tax_note'])
                <div class="pa-sum pa-muted"><dt>Sales tax</dt><dd>Added at payment</dd></div>
            @endif
            <div class="pa-sum pa-sum-total"><dt class="pa-body-s">Total</dt><dd class="pa-price" x-text="money(total)">${{ number_format($d['estimated_total'], 2) }}</dd></div>
        </dl>
        @if (! empty($d['fit']['vehicle']) && ($d['fit']['covered'] ?? 0) > 0)
            <div class="pa-good mt-2.5">
                <x-ui.icon name="shield" class="h-[18px] w-[18px] shrink-0" />
                <p class="pa-small flex-1">{{ $d['fit']['covered'] }} {{ $d['fit']['covered'] === 1 ? 'item is' : 'items are' }} covered by the Fit Guarantee for your {{ $d['fit']['vehicle'] }}.</p>
            </div>
        @endif
    </section>

    <div class="pa-paybar">
        <button class="pa-btn pa-btn-primary pa-btn-lg w-full gap-2" :disabled="paying || !d.count || (d.blocked || []).length > 0">
            <x-ui.icon name="shield" class="h-5 w-5" /> <span x-text="paying ? 'Placing your order…' : `Pay ${money(total)}`">Pay</span>
        </button>
        <p class="pa-muted mt-2 text-center text-[11px] leading-4">Payment is held until delivery. Apple Pay, Google Pay and cards by Stripe.</p>
    </div>

    {{-- The app's "placing your order" screen (mobile/src/motion/Processing.tsx) while the order is saved and Stripe opens. --}}
    <template x-teleport="body">
        <div class="pa-processing md:hidden" x-show="paying" x-cloak x-transition.opacity.duration.200ms role="status" aria-live="polite">
            <x-ui.logo variant="symbol" class="h-10 w-auto" />
            <p class="pa-h2 mt-6">Placing your order</p>
            <p class="pa-small pa-muted mt-1">Saving your order and opening secure payment.</p>
            <div class="pa-processing-bar" aria-hidden="true"><i></i></div>
            <p class="pa-small pa-muted">Please keep this page open.</p>
        </div>
    </template>
</form>
