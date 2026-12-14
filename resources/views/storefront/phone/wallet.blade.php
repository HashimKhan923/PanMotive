{{-- Wallet = the app's (mobile/src/app/wallet.tsx). --}}
@php
    $balance = (float) auth()->user()->wallet_balance;
    $link = route('register', ['ref' => $referralCode]);
@endphp
<div class="pa-flow md:hidden" style="padding-bottom: 40px">
    <div class="pa-wcard"
         x-data="{ v: 0, to: {{ $balance }}, init() { if (matchMedia('(prefers-reduced-motion: reduce)').matches) { this.v = this.to; return; } const t0 = performance.now(); const step = (t) => { const k = Math.min(1, (t - t0) / 900); this.v = this.to * (1 - Math.pow(1 - k, 3)); if (k < 1) requestAnimationFrame(step); }; requestAnimationFrame(step); } }">
        <span class="pa-wcard-cut" aria-hidden="true"></span>
        <p class="text-[12px] leading-4" style="color: rgba(255,255,255,.85)">Available credit</p>
        <p class="pa-wbig" x-text="'$' + v.toFixed(2)">${{ number_format($balance, 2) }}</p>
        <p class="pa-small" style="color: rgba(255,255,255,.85)">Use it at checkout — up to half of the parts in an order.</p>
    </div>

    <div class="pa-panel" x-data="{ code: @js($referralCode), link: @js($link) }">
        <p class="pa-h3">Invite a friend</p>
        <p class="pa-small pa-muted mt-1">Share your code. You both get credit when they place their first order.</p>
        <div class="mt-2.5 flex gap-2.5">
            <button type="button" class="pa-btn pa-btn-outline flex-1 gap-1.5"
                    @click="navigator.clipboard.writeText(code).then(() => $dispatch('toast', { message: 'Code copied' }))">
                <x-ui.icon name="copy" class="h-4 w-4" /> <span x-text="code">{{ $referralCode }}</span>
            </button>
            <button type="button" class="pa-btn pa-btn-primary gap-1.5"
                    @click="navigator.share ? navigator.share({ text: 'Get parts that fit on Panmotive: ' + link }).catch(() => {}) : navigator.clipboard.writeText(link).then(() => $dispatch('toast', { message: 'Link copied' }))">
                <x-ui.icon name="external" class="h-4 w-4" /> Share
            </button>
        </div>
    </div>

    <p class="pa-h3 mt-2">History</p>
    @forelse ($transactions as $tx)
        <div class="pa-tx">
            <span class="pa-tx-icon {{ $tx->amount >= 0 ? 'is-in' : '' }}"><x-ui.icon :name="$tx->amount >= 0 ? 'plus' : 'minus'" class="h-4 w-4" /></span>
            <div class="min-w-0 flex-1">
                <p class="pa-small-s truncate">{{ $tx->description }}</p>
                <p class="pa-muted text-[11px] leading-4">{{ $tx->created_at->format('M j, Y') }}</p>
            </div>
            <span class="pa-small-s {{ $tx->amount >= 0 ? 'text-[rgb(var(--c-success))]' : '' }}">{{ $tx->amount >= 0 ? '+' : '−' }}${{ number_format(abs($tx->amount), 2) }}</span>
        </div>
    @empty
        <p class="pa-small pa-muted mt-2">Cashback from delivered orders shows up here.</p>
    @endforelse

    @if ($transactions->hasPages())
        <div class="mt-4 flex gap-2.5">
            @if (! $transactions->onFirstPage())<a href="{{ $transactions->previousPageUrl() }}" class="pa-btn pa-btn-outline flex-1">Newer</a>@endif
            @if ($transactions->hasMorePages())<a href="{{ $transactions->nextPageUrl() }}" class="pa-btn pa-btn-outline flex-1">Older</a>@endif
        </div>
    @endif
</div>
