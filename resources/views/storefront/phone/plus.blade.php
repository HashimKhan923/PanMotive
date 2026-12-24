{{-- Panmotive Plus = the app's (mobile/src/app/plus.tsx). --}}
@php
    $u = auth()->user();
    $money = fn ($v) => '$'.number_format((float) $v, 2);
    $perkList = count($perks) ? $perks : ['Free shipping on every order, no minimum', '2% extra cashback on all purchases'];
    $showBar = ! $active || ($u && $u->plus_auto_renew);
@endphp
<div class="pa-flow md:hidden">
    @if (session('success'))
        <p class="pa-good pa-small-s" role="status">{{ session('success') }}</p>
    @endif
    @if ($errors->has('plus'))
        <p class="pa-bad pa-small-s" role="alert">{{ $errors->first('plus') }}</p>
    @endif

    <div class="pa-phero">
        <span class="pa-phero-cut" aria-hidden="true"></span>
        <div class="relative">
            <x-ui.logo variant="symbol" class="h-9" />
            <p class="pa-h1 mt-3.5">{{ $active ? 'You\'re a Plus member' : 'Free shipping. Every order.' }}</p>
            <p class="pa-body mt-1" style="color: rgba(255,255,255,.8)">
                @if ($active && $u?->plus_until)
                    Active through {{ $u->plus_until->format('F j, Y') }}{{ $u->plus_auto_renew ? ', renews automatically' : '' }}.
                @else
                    ${{ number_format($price, 0) }}/year by card or Panmotive credit.
                @endif
            </p>
        </div>
    </div>

    @foreach ($perkList as $perk)
        <div class="pa-perk">
            <span class="pa-perk-tick"><x-ui.icon name="check" class="h-4 w-4" /></span>
            <span class="flex-1">{{ $perk }}</span>
        </div>
    @endforeach

    @if (! $active && $u)
        <p class="pa-small pa-muted">Your wallet: {{ $money($u->wallet_balance) }}. Membership fees are non-refundable.</p>
    @endif
    @if ($active && $u?->plus_auto_renew)
        <p class="pa-small pa-muted">
            Renews from your Panmotive credit, then {{ $u->pm_last_four ? 'your '.ucfirst($u->pm_type ?? 'card').' ending '.$u->pm_last_four : 'a card on file' }}.
            <a href="{{ route('card.create') }}" class="underline">{{ $u->pm_last_four ? 'Change card' : 'Add a card' }}</a>
        </p>
    @endif

    @if ($showBar)
        <div class="pa-paybar md:hidden">
            @if ($active)
                <form method="POST" action="{{ route('plus.cancel') }}" onsubmit="return confirm('Turn off auto-renew? Your membership stays active until it ends.')">
                    @csrf
                    <button class="pa-btn pa-btn-outline w-full">Turn off auto-renew</button>
                </form>
            @elseif ($u && ! \App\Services\Orders\CheckoutService::isOpen())
                <p class="pa-small pa-muted text-center">Checkout is closed for now, so you can't join yet.</p>
            @elseif ($u)
                <form method="POST" action="{{ route('plus.join') }}" class="flex flex-col gap-2">
                    @csrf
                    <input type="hidden" name="auto_renew" value="1">
                    <button name="method" value="card" class="pa-btn pa-btn-primary pa-btn-lg w-full">Join for {{ $money($price) }}/year</button>
                    @if ($walletCovers)
                        <button name="method" value="wallet" class="pa-btn pa-btn-outline w-full">Pay with Panmotive credit</button>
                    @endif
                </form>
            @else
                <a href="{{ route('login', ['redirect' => route('plus.show')]) }}" class="pa-btn pa-btn-primary pa-btn-lg w-full">Sign in to join</a>
            @endif
        </div>
    @endif
</div>
