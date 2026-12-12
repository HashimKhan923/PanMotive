{{-- Saved parts = the app's (mobile/src/app/wishlist.tsx). $phone is SavedParts::cards, the same data the app gets. --}}
@php($dropped = $phone->whereNotNull('dropped_by')->count())
<div class="pb-10 pt-4 md:hidden">
    @if ($dropped)
        <p class="pa-good pa-small-s mx-4 mb-3.5"><x-ui.icon name="tag" class="h-[18px] w-[18px] shrink-0" /> <span class="flex-1">{{ $dropped }} saved {{ $dropped === 1 ? 'part has' : 'parts have' }} dropped in price.</span></p>
    @endif
    @if ($phone->isEmpty())
        <div class="pa-empty">
            <span class="pa-empty-icon"><x-ui.icon name="heart" class="h-8 w-8" /></span>
            <p class="pa-h3 mt-4">Nothing saved yet</p>
            <p class="pa-small pa-muted mt-1.5">Tap the heart on any part to keep it here. We'll tell you if the price drops.</p>
            <a href="{{ route('products.index') }}" class="pa-btn pa-btn-primary mt-5">Browse parts</a>
        </div>
    @else
        <div class="pa-grid">
            @foreach ($phone as $p)
                {{-- Tapping the heart takes the part off this page, like the app (only once the saved list has loaded). --}}
                <div class="relative" wire:key="pwl-{{ $p['id'] }}" x-data x-show="!$store.wishlist.ready || $store.wishlist.has({{ $p['id'] }})">
                    <x-phone.product-card :p="$p" style="width: auto; height: 100%" />
                    @if ($p['dropped_by'])
                        <span class="pa-drop">↓ ${{ number_format($p['dropped_by'], 2) }} since saved</span>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
