{{-- Order page = the app's (mobile/src/app/order/[number].tsx). $o is OrderDetail::detail, the same data the app gets. --}}
@php
    $money = fn ($v) => '$'.number_format((float) $v, 2);
    $at = fn ($iso, $f) => $iso ? \Illuminate\Support\Carbon::parse($iso)->format($f) : '';
    $models = $order->items->keyBy('id');
    $t = $o['totals'];
    $rows = [['Items', $t['subtotal'], true], ['Shipping', $t['shipping'], true], ['Sales tax', $t['tax'], false], ['Discounts', -$t['discount'], false], ['Wallet credit', -$t['credits'], false]];
@endphp
<div class="pa-flow md:hidden" style="padding-bottom: 40px" x-data="{ sheet: null }">
    @if (session('success') || session('status'))
        <p class="pa-good pa-small-s" role="status">{{ session('success') ?? session('status') }}</p>
    @endif
    @if ($errors->any())
        <p class="pa-bad pa-small-s" role="alert">{{ $errors->first() }}</p>
    @endif

    <div class="pa-panel !p-3.5">
        <div class="flex items-center justify-between gap-3">
            <div>
                <p class="pa-small pa-muted">Placed {{ $at($o['placed_at'], 'F j, Y') }}</p>
                <p class="pa-h2 mt-0.5">{{ $o['status_label'] }}</p>
            </div>
            <p class="pa-price">{{ $money($t['total']) }}</p>
        </div>
        @if (! empty($o['status_note']))
            <p class="pa-small pa-muted mt-1">{{ $o['status_note'] }}</p>
        @endif
        <div class="mt-4">
            <div class="pa-otrack"><i style="width: {{ max(0, $o['progress'] - 1) / 3 * 100 }}%"></i></div>
            <div class="mt-1.5 flex justify-between text-[11px] leading-4">
                @foreach (['Placed', 'Paid', 'Shipped', 'Delivered'] as $i => $s)
                    <span class="{{ $o['progress'] > $i ? '' : 'pa-muted' }}">{{ $s }}</span>
                @endforeach
            </div>
        </div>
    </div>

    @if ($o['status'] === 'placed' && $o['pay_by'])
        <div class="pa-panel pa-due !p-3.5">
            <p class="pa-body-s">This order hasn't been paid yet.</p>
            <p class="pa-small pa-muted">Pay by {{ $at($o['pay_by'], 'M j, g:i A') }} or it will be cancelled and the items released.</p>
            <a href="{{ route('orders.pay', $order) }}" class="pa-btn pa-btn-primary mt-2.5 w-full">Pay {{ $money($t['total']) }} now</a>
        </div>
    @endif

    @foreach ($o['items'] as $it)
        @php
            $m = $models[$it['id']];
        @endphp
        <div class="pa-panel !p-3.5">
            <a @if ($it['slug']) href="{{ route('products.show', $it['slug']) }}" @endif class="flex gap-3">
                @if ($it['image'])
                    <img src="{{ $it['image'] }}" alt="" class="h-16 w-16 shrink-0 rounded-xl bg-surface-2 object-cover">
                @else
                    <span class="pa-muted grid h-16 w-16 shrink-0 place-items-center rounded-xl bg-surface-2"><x-ui.icon name="image" class="h-6 w-6" /></span>
                @endif
                <span class="min-w-0 flex-1">
                    <span class="pa-small-s line-clamp-2">{{ $it['title'] }}</span>
                    @if ($it['variant'])<span class="pa-small block">{{ $it['variant'] }}</span>@endif
                    <span class="pa-small pa-muted block">Qty {{ $it['quantity'] }} × {{ $money($it['unit_price']) }} · {{ $money($it['line_total']) }}</span>
                    @if ($it['seller'])<span class="pa-small pa-muted block truncate">Sold by <b class="font-semibold text-fg">{{ $it['seller']['name'] }}</b></span>@endif
                    @if (! empty($it['delivery']))<span class="pa-small pa-muted block truncate">Delivery: {{ $it['delivery'] }}</span>@endif
                    @if ($it['fit'])<span class="pa-small block truncate {{ $it['fit']['guaranteed'] ? 'text-success' : 'pa-muted' }}">{{ $it['fit']['guaranteed'] ? 'Fit Guarantee: fits your '.$it['fit']['vehicle'] : 'For your '.$it['fit']['vehicle'] }}</span>@endif
                    <span class="pa-pill mt-1.5">{{ $it['status_label'] }}</span>
                </span>
            </a>

            @if ($it['tracking'])
                <a @if ($it['tracking']['url']) href="{{ $it['tracking']['url'] }}" target="_blank" rel="noopener" @endif class="mt-3 flex items-center gap-2.5 rounded-xl bg-surface-2 p-3">
                    <x-ui.icon name="truck" class="h-[18px] w-[18px] shrink-0" />
                    <span class="min-w-0 flex-1">
                        <span class="pa-small-s block">{{ $it['tracking']['carrier'] }}</span>
                        <span class="pa-small pa-muted block truncate tracking-wide">{{ $it['tracking']['number'] }}</span>
                    </span>
                    @if ($it['tracking']['url'])
                        <span class="pa-small-s underline">Track</span>
                    @endif
                </a>
            @endif

            @if (count($it['timeline']))
                <ol class="pa-timeline">
                    @foreach ($it['timeline'] as $s)
                        <li>
                            <p class="pa-small-s">{{ $s['label'] }}</p>
                            <p class="pa-muted text-[11px] leading-4">{{ $at($s['at'], 'M j, g:i A') }}{{ $s['note'] ? ' · '.$s['note'] : '' }}</p>
                        </li>
                    @endforeach
                </ol>
            @endif

            @if ($r = $it['return'])
                <div class="mt-3 grid gap-1 rounded-xl border border-line p-3">
                    <p class="pa-small-s flex justify-between gap-2"><span>Return {{ $r['rma'] }}</span><span class="pa-muted capitalize">{{ $r['status'] }}</span></p>
                    <p class="pa-small pa-muted">{{ $r['reason'] }}{{ $r['resolution'] ? ': '.$r['resolution'] : '' }}</p>
                    @if ($r['fit_guarantee'])
                        <p class="pa-small text-success">Covered by the Fit Guarantee: full refund, free return shipping.</p>
                    @endif
                    @if (! empty($r['label']) && $r['status'] === 'approved')
                        <p class="pa-small">Prepaid return label · {{ $r['label']['carrier'] }} · {{ $r['label']['paid_by'] === 'buyer' ? $money($r['label']['cost']).' off your refund' : 'free, paid by the store' }}</p>
                        <a href="{{ $r['label']['url'] }}" target="_blank" rel="noopener" class="pa-btn pa-btn-primary pa-btn-sm">Print return label</a>
                    @endif
                    @if ($r['escalated'])
                        <p class="pa-small-s">Escalated. A Panmotive specialist is reviewing.</p>
                    @elseif ($r['can_escalate'])
                        <button type="button" class="pa-btn pa-btn-ghost pa-btn-sm" @click="sheet = 'escalate-{{ $it['id'] }}'">Not resolving? Escalate to Panmotive</button>
                    @endif
                </div>
            @endif

            @if ($it['claim'])
                <p class="pa-small pa-muted mt-2">Claim {{ $it['claim']['number'] }}: {{ $it['claim']['reason'] }} ({{ str_replace('_', ' ', $it['claim']['status']) }})</p>
            @endif

            <div class="mt-3 flex flex-wrap gap-2 empty:hidden">
                @if ($it['can']['confirm_delivery'])
                    <form method="POST" action="{{ route('orders.confirm-delivery', $m) }}" x-data="{ b: false }" @submit="b = true">
                        @csrf
                        <button class="pa-btn pa-btn-primary pa-btn-sm gap-1.5" :disabled="b"><x-ui.icon name="check" class="h-4 w-4" /> Confirm delivery</button>
                    </form>
                @endif
                @if ($it['can']['return'])
                    <button type="button" class="pa-btn pa-btn-outline pa-btn-sm" @click="sheet = 'return-{{ $it['id'] }}'">Return</button>
                @endif
                @if ($it['can']['review'])
                    <a href="{{ route('products.show', $it['slug']) }}#reviews" class="pa-btn pa-btn-outline pa-btn-sm gap-1.5"><x-ui.icon name="star" class="h-4 w-4" /> Review</a>
                @endif
                @if ($it['can']['message_seller'])
                    <form method="POST" action="{{ route('orders.contact-seller', $m) }}">
                        @csrf
                        <button class="pa-btn pa-btn-ghost pa-btn-sm gap-1.5"><x-ui.icon name="message" class="h-4 w-4" /> Message seller</button>
                    </form>
                @endif
                @if ($it['can']['claim'])
                    <button type="button" class="pa-btn pa-btn-ghost pa-btn-sm" @click="sheet = 'claim-{{ $it['id'] }}'">Problem? Open a claim</button>
                @endif
            </div>
            @if ($it['can']['return'] && $it['return_deadline'])
                <p class="pa-muted mt-1 text-[11px] leading-4">Returns open until {{ $at($it['return_deadline'], 'M j') }}</p>
            @endif
        </div>
    @endforeach

    <div class="pa-panel !p-3.5">
        <h2 class="pa-h3 mb-2">Summary</h2>
        <dl class="pa-small">
            @foreach ($rows as [$label, $v, $always])
                @if ($always || abs($v) > 0)
                    <div class="pa-sum"><dt class="pa-muted">{{ $label }}</dt><dd class="{{ $v < 0 ? 'text-success' : '' }}">{{ $label === 'Shipping' && $v == 0 ? 'Free' : ($v < 0 ? '−'.$money(-$v) : $money($v)) }}</dd></div>
                @endif
            @endforeach
            <div class="pa-sum mt-1.5"><dt class="pa-body-s">Total</dt><dd class="pa-price">{{ $money($t['total']) }}</dd></div>
        </dl>
    </div>

    @if ($a = $o['ship_to'])
        <div class="pa-panel !p-3.5">
            <h2 class="pa-h3 mb-1.5">Shipping to</h2>
            <p class="pa-small-s">{{ $a['name'] ?? '' }}</p>
            <p class="pa-small">{{ collect([$a['line1'] ?? null, $a['line2'] ?? null])->filter()->implode(', ') }}</p>
            <p class="pa-small">{{ $a['city'] ?? '' }}{{ ! empty($a['state']) ? ', '.$a['state'] : '' }} {{ $a['postal_code'] ?? '' }}</p>
            <p class="pa-small">United States</p>
            @if (! empty($a['phone']))<p class="pa-small pa-muted">{{ \App\Rules\UsPhone::display($a['phone']) }}</p>@endif
        </div>
    @endif

    <div class="pa-panel !p-3.5">
        <h2 class="pa-h3 mb-1">Need help?</h2>
        <a href="{{ route('help') }}" class="flex min-h-10 items-center gap-2.5"><x-ui.icon name="message" class="pa-muted h-[18px] w-[18px]" /><span class="pa-small flex-1">Chat with support</span><x-ui.icon name="chevron-right" class="pa-muted h-4 w-4" /></a>
        <a href="{{ route('fit-guarantee') }}" class="flex min-h-10 items-center gap-2.5"><x-ui.icon name="shield" class="pa-muted h-[18px] w-[18px]" /><span class="pa-small flex-1">How the Fit Guarantee works</span><x-ui.icon name="chevron-right" class="pa-muted h-4 w-4" /></a>
    </div>

    @foreach ($o['items'] as $it)
        @php
            $m = $models[$it['id']];
            $sheets = array_filter([
                $it['can']['return'] ? ['return', 'Request a return', route('orders.return', $m), collect($it['return_reasons'])->map(fn ($r) => ['key' => $r, 'label' => $r])] : null,
                $it['can']['claim'] ? ['claim', 'Buyer-protection claim', route('orders.claim', $m), $o['claim_reasons']] : null,
                ($it['return']['can_escalate'] ?? false) ? ['escalate', 'Escalate to Panmotive', route('orders.return.escalate', $it['return']['id']), collect()] : null,
            ]);
        @endphp
        @foreach ($sheets as [$kind, $title, $action, $options])
            <x-phone.sheet :open="'sheet === \''.$kind.'-'.$it['id'].'\''" close="sheet = null" :title="$title">
                <form method="POST" action="{{ $action }}" class="flex min-h-0 flex-col" x-data="{ reason: '', detail: '', busy: false }" @submit="busy = true">
                    @csrf
                    <div class="grid flex-1 gap-2 overflow-y-auto px-4 pb-3">
                        @if ($kind === 'return' && ($it['fit']['guaranteed'] ?? false))
                            <p class="pa-good pa-small">Listed as fitting your {{ $it['fit']['vehicle'] }}, so the Fit Guarantee covers it: full refund and free return shipping if it doesn't fit.</p>
                        @endif
                        @foreach ($options as $opt)
                            <label class="pa-radio" :class="reason === @js($opt['key']) && 'is-on'">
                                <input type="radio" name="reason" value="{{ $opt['key'] }}" x-model="reason" class="sr-only"><i></i>
                                <span class="pa-small-s flex-1">{{ $opt['label'] }}</span>
                            </label>
                        @endforeach
                        <textarea name="{{ $kind === 'escalate' ? 'note' : 'detail' }}" x-model="detail" maxlength="1000" class="pa-area" aria-label="Details"
                                  placeholder="{{ $kind === 'claim' ? 'What happened? (required)' : 'Add any details (optional)' }}"></textarea>
                        @if ($kind === 'claim')
                            <p class="pa-small pa-muted">The seller has 72 hours to respond before Panmotive steps in.</p>
                        @endif
                    </div>
                    <div class="pa-sheet-foot">
                        <button class="pa-btn pa-btn-primary w-full" :disabled="busy || {{ ['escalate' => 'false', 'claim' => '!reason || detail.trim().length < 2', 'return' => '!reason'][$kind] }}">{{ $kind === 'escalate' ? 'Escalate' : 'Submit' }}</button>
                    </div>
                </form>
            </x-phone.sheet>
        @endforeach
    @endforeach
</div>
