@props(['products', 'next' => null])
{{-- Two-column product grid (the app's FlashList numColumns=2), loading the next page as you scroll.
     The next page is fetched as HTML and its [data-pa-grid] cards are appended — no extra API. --}}
<div x-data="paGrid(@js($next))">
    <div class="pa-grid" data-pa-grid x-ref="grid">
        @foreach ($products as $p)
            <x-phone.product-card :p="$p" />
        @endforeach
    </div>
    <div x-ref="more" class="flex justify-center py-6" x-show="next" x-cloak>
        <span class="pa-small pa-muted" x-show="loading">Loading more…</span>
        <a :href="next" class="pa-btn pa-btn-outline" x-show="!loading" @click.prevent="load()">Show more</a>
    </div>
    <span hidden data-pa-next="{{ $next }}"></span>
</div>
