@props(['slides', 'effect' => 'cut', 'seconds' => 6, 'captions' => true])
{{-- The right half of the homepage hero: admin photos (Admin → Content → Homepage banners, spot
     "Top of homepage, right half") that change on their own. All motion lives in
     resources/js/hero-slider.js and stops under reduced motion. Without JavaScript the first photo shows. --}}
@php
    $slides = collect($slides)->filter(fn ($b) => $b->imageUrl())->values();
    $many = $slides->count() > 1;
    $effect = array_key_exists($effect, \App\Models\Banner::HERO_EFFECTS) ? $effect : 'cut';
    $seconds = max(3, min(20, (int) $seconds));
    $pad = fn ($n) => str_pad((string) $n, 2, '0', STR_PAD_LEFT);
@endphp
@if ($slides->isNotEmpty())
<div data-hero-slider data-effect="{{ $effect }}" data-seconds="{{ $seconds }}"
     class="pm-hero-slider relative isolate mx-auto aspect-[4/5] w-full max-w-[34rem] overflow-hidden rounded-3xl bg-brand shadow-[0_40px_80px_-36px_rgb(23_24_29/.6)] ring-1 ring-line sm:aspect-video sm:max-w-none lg:aspect-[4/5] lg:max-w-[30rem] lg:mr-0"
     role="region" aria-label="Featured" @if ($many) aria-roledescription="carousel" tabindex="0" @endif>

    @foreach ($slides as $i => $b)
        @php
            $tag = $b->button_url ? 'a' : 'div';
            $hasWords = $captions && ($b->eyebrow || $b->title || $b->subtitle || ($b->button_url && $b->button_label));
        @endphp
        <{{ $tag }} data-hero-slide
            @if ($b->button_url) href="{{ $b->button_url }}" @if (str_starts_with($b->button_url, 'http')) rel="noopener" @endif @endif
            class="pm-hero-slide group absolute inset-0 block {{ $i === 0 ? 'is-active' : '' }}"
            @if ($many) role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} of {{ $slides->count() }}{{ $b->title ? ': '.$b->title : '' }}" @endif
            @if ($i > 0) inert aria-hidden="true" @endif>
            <div data-hero-media class="absolute inset-0 overflow-hidden">
                <img src="{{ $b->imageUrl() }}" alt="{{ $b->title ?: $b->eyebrow ?: '' }}"
                     loading="{{ $i === 0 ? 'eager' : 'lazy' }}" @if ($i === 0) fetchpriority="high" @endif decoding="async"
                     class="pm-banner-kenburns h-full w-full object-cover">
            </div>
            @if ($hasWords)
                <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/85 via-black/25 to-transparent" aria-hidden="true"></div>
                <div class="absolute inset-x-0 bottom-0 p-6 sm:p-8 {{ $many ? 'pb-20 sm:pb-20' : '' }} text-white [text-shadow:0_1px_2px_rgb(0_0_0/.5)]">
                    @if ($b->eyebrow)
                        <p data-hero-in class="inline-flex items-center gap-3 text-xs font-semibold uppercase tracking-[.2em] text-white/85">
                            <span class="h-px w-8 bg-accent" aria-hidden="true"></span>{{ $b->eyebrow }}
                        </p>
                    @endif
                    @if ($b->title)
                        <p data-hero-in class="mt-3 max-w-md text-2xl/8 font-bold tracking-tight sm:text-3xl/10">{{ $b->title }}</p>
                    @endif
                    @if ($b->subtitle)
                        <p data-hero-in class="mt-2 max-w-md text-sm text-white/85 sm:text-base">{{ $b->subtitle }}</p>
                    @endif
                    @if ($b->button_url && $b->button_label)
                        <span data-hero-in class="mt-4 inline-flex items-center gap-2 text-sm font-semibold">
                            {{ $b->button_label }} <x-ui.icon name="arrow-right" class="w-4 h-4 transition-transform duration-300 group-hover:translate-x-1" />
                        </span>
                    @endif
                </div>
            @endif
        </{{ $tag }}>
    @endforeach

    {{-- The red band that rides the edge of the forward-cut wipe. --}}
    <div data-hero-band class="pm-hero-band" aria-hidden="true"></div>

    @if ($many)
        {{-- Progress: one segment per photo, the current one fills up. --}}
        <div class="absolute inset-x-5 top-5 z-30 flex gap-1.5">
            @foreach ($slides as $i => $b)
                <button type="button" data-hero-dot aria-label="Show photo {{ $i + 1 }}" aria-current="{{ $i === 0 ? 'true' : 'false' }}"
                        class="group/dot relative h-6 flex-1 cursor-pointer">
                    <span class="absolute inset-x-0 top-1/2 h-1 -translate-y-1/2 overflow-hidden rounded-full bg-white/30 transition group-hover/dot:bg-white/50">
                        <span data-fill class="absolute inset-0 origin-left scale-x-0 rounded-full bg-white"></span>
                    </span>
                </button>
            @endforeach
        </div>
        <div class="absolute bottom-5 right-5 z-30 flex items-center gap-2">
            <span data-hero-count class="mr-1 text-xs font-semibold tabular-nums text-white/90 [text-shadow:0_1px_2px_rgb(0_0_0/.6)]">{{ $pad(1) }} / {{ $pad($slides->count()) }}</span>
            <button type="button" data-hero-prev aria-label="Previous photo" class="grid h-11 w-11 place-items-center rounded-full bg-black/40 text-white ring-1 ring-white/25 backdrop-blur transition hover:bg-black/60">
                <x-ui.icon name="arrow-right" class="w-4 h-4 rotate-180" />
            </button>
            <button type="button" data-hero-next aria-label="Next photo" class="grid h-11 w-11 place-items-center rounded-full bg-black/40 text-white ring-1 ring-white/25 backdrop-blur transition hover:bg-black/60">
                <x-ui.icon name="arrow-right" class="w-4 h-4" />
            </button>
        </div>
    @endif
</div>
@endif
