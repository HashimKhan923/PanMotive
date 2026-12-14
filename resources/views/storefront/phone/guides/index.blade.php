{{-- Buying guides = the app's (mobile/src/app/guides.tsx). --}}
<div class="pa-flow md:hidden" style="padding-bottom: 40px">
    @forelse ($guides as $g)
        <a href="{{ route('guides.show', $g->slug) }}" class="pa-panel pa-press block overflow-hidden !p-0" style="margin-bottom: 14px">
            @if ($g->coverUrl())
                <img src="{{ $g->coverUrl() }}" alt="" loading="lazy" class="aspect-video w-full bg-surface-2 object-cover">
            @endif
            <div class="grid gap-1.5 p-3.5">
                <p class="pa-muted text-[12px] leading-4">{{ $g->readingMinutes() }} min read</p>
                <p class="pa-body-s line-clamp-2">{{ $g->title }}</p>
                @if ($g->excerpt)<p class="pa-small pa-muted line-clamp-2">{{ $g->excerpt }}</p>@endif
            </div>
        </a>
    @empty
        <div class="pa-empty">
            <span class="pa-empty-icon"><x-ui.icon name="list" class="h-8 w-8" /></span>
            <p class="pa-h3 mt-4">No guides yet</p>
            <p class="pa-small pa-muted mt-1" style="max-width: 280px">How-to guides for choosing and fitting parts will appear here.</p>
        </div>
    @endforelse

    @if ($guides->hasPages())
        <div class="mt-2 flex gap-2.5">
            @if (! $guides->onFirstPage())<a href="{{ $guides->previousPageUrl() }}" class="pa-btn pa-btn-outline flex-1">Previous</a>@endif
            @if ($guides->hasMorePages())<a href="{{ $guides->nextPageUrl() }}" class="pa-btn pa-btn-outline flex-1">Show more</a>@endif
        </div>
    @endif
</div>
