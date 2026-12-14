{{-- Affiliate links = the app's (mobile/src/app/affiliates.tsx), plus earnings the website already showed. --}}
<div class="pa-flow md:hidden" style="padding-bottom: 40px">
    <p class="pa-body pa-muted mb-3">Some stores pay a commission when someone buys through your link. Join from a store's page.</p>
    @forelse ($affiliates as $a)
        <div class="pa-panel grid gap-0.5 !p-3.5" x-data="{ link: @js(url('/a/'.$a->code)) }">
            <p class="pa-body-s">{{ $a->program?->seller?->sellerProfile?->business_name ?? 'Store' }}</p>
            <p class="pa-small pa-muted">
                {{ rtrim(rtrim(number_format((float) ($a->program?->commission_pct ?? 0), 2), '0'), '.') }}% commission ·
                {{ $a->conversions_count }} {{ $a->conversions_count === 1 ? 'sale' : 'sales' }} · {{ ucfirst($a->status) }}
            </p>
            <p class="pa-small">${{ number_format((float) $a->earnings, 2) }} earned · <span class="pa-muted">${{ number_format((float) $a->paid_out, 2) }} paid</span></p>
            @if ($a->status === 'approved')
                <button type="button" class="pa-btn pa-btn-outline pa-btn-sm mt-2 gap-1.5 justify-self-start"
                        @click="navigator.clipboard.writeText(link).then(() => $dispatch('toast', { message: 'Link copied' }))">
                    <x-ui.icon name="copy" class="h-4 w-4" /> Copy my link
                </button>
            @elseif ($a->status === 'pending')
                <p class="pa-small pa-muted mt-1">Waiting on the seller to approve you.</p>
            @endif
        </div>
    @empty
        <div class="pa-empty">
            <span class="pa-empty-icon"><x-ui.icon name="users" class="h-8 w-8" /></span>
            <p class="pa-h3 mt-4">No affiliate programs yet</p>
            <p class="pa-small pa-muted mt-1" style="max-width: 280px">Look for an affiliate program on a store you like.</p>
        </div>
    @endforelse
</div>
