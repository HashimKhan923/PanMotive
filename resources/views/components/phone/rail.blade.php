@props(['products' => [], 'more' => null, 'moreLabel' => 'Show more', 'moreHint' => 'See the full list'])
{{-- The app's one-row slider (mobile/src/ui/Section.tsx ProductRail): up to 10 cards that snap one by
     one, then a "Show more" card, and a thin red progress bar that follows the swipe. --}}
@php($items = collect($products)->take(10))
@if ($items->isNotEmpty())
<div x-data="{ share: 1, pos: 0,
        measure() { const r = this.$refs.rail; this.share = Math.min(1, r.clientWidth / Math.max(r.scrollWidth, 1)); const t = r.scrollWidth - r.clientWidth; this.pos = t > 0 ? r.scrollLeft / t : 0; } }"
     x-init="$nextTick(() => measure())" @resize.window.debounce.150ms="measure()">
    <div class="pa-rail" x-ref="rail" @scroll.passive="measure()">
        @foreach ($items as $p)
            <x-phone.product-card :p="$p" />
        @endforeach
        @if ($more)
            <a href="{{ $more }}" class="pa-more" aria-label="{{ $moreLabel }}">
                <span class="pa-more-cut"></span>
                <span class="pa-more-cut2"></span>
                <span class="pa-more-btn"><x-ui.icon name="arrow-right" class="h-6 w-6 text-white" /></span>
                <span class="relative grid gap-1">
                    <span class="pa-more-bar"></span>
                    <span class="pa-h3 text-white">{{ $moreLabel }}</span>
                    <span class="pa-small text-white/70">{{ $moreHint }}</span>
                </span>
            </a>
        @endif
    </div>
    <div class="pa-progress" x-show="share < 1" x-cloak>
        <i :style="`width: ${share * 100}%; transform: translateX(${pos * (1 - share) / share * 100}%)`"></i>
    </div>
</div>
@endif
