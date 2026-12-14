{{-- One buying guide = the app's (mobile/src/app/guide/[slug].tsx). $body is sanitised in GuideController::bodyWithToc. --}}
@php
    $phoneParts = $parts->isNotEmpty() ? (new \App\Http\Resources\Shop\ShopPresenter)->cards($parts) : [];
@endphp
<article class="md:hidden" style="padding-bottom: 40px">
    @if ($guide->coverUrl())
        <img src="{{ $guide->coverUrl() }}" alt="" fetchpriority="high" class="aspect-video w-full bg-surface-2 object-cover">
    @endif
    <div class="px-4 pt-[18px]">
        <p class="pa-muted text-[12px] leading-4">{{ $guide->readingMinutes() }} min read</p>
        <h1 class="pa-h1 mt-1.5">{{ $guide->title }}</h1>
        @if ($guide->excerpt)<p class="pa-body pa-muted mt-2">{{ $guide->excerpt }}</p>@endif

        @if (count($toc) > 1)
            <nav class="pa-panel my-4 grid gap-1.5 !p-3.5" aria-label="In this guide">
                <p class="pa-small-s">In this guide</p>
                @foreach ($toc as $t)
                    <a href="#{{ $t['id'] }}" class="pa-small pa-muted">· {{ $t['text'] }}</a>
                @endforeach
            </nav>
        @endif

        <div class="prose-pm pa-guide mt-4">{!! $body !!}</div>

        <a href="{{ route('fit-guarantee') }}" class="pa-note pa-small mt-6 flex items-start gap-2.5">
            <x-ui.icon name="shield" class="mt-px h-4 w-4 flex-none" />
            <span>Every part shows the vehicles it fits. If a part listed for your car doesn't fit, the <span class="font-semibold underline">Fit Guarantee</span> has you covered.</span>
        </a>
    </div>

    @if ($phoneParts)
        <div class="mt-6">
            <x-phone.section-title title="Parts for this job" :action="$landing ? 'See all' : null" :href="$landing?->url()" />
            <x-phone.rail :products="$phoneParts" />
        </div>
    @endif

    @if ($related->isNotEmpty())
        <div class="mt-6 grid gap-2.5 px-4">
            <p class="pa-h3">More guides</p>
            @foreach ($related as $r)
                <a href="{{ route('guides.show', $r->slug) }}" class="pa-panel pa-press flex items-center gap-2.5 !mb-0 !p-3.5">
                    <span class="pa-body-s line-clamp-2 flex-1">{{ $r->title }}</span>
                    <x-ui.icon name="chevron-right" class="h-[18px] w-[18px] pa-muted" />
                </a>
            @endforeach
        </div>
    @endif
</article>
