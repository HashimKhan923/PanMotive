@props(['slides', 'effect' => 'cut', 'seconds' => 6, 'captions' => true])
{{-- The photo half of the homepage hero panel: admin photos (Admin → Content → Homepage banners, spot
     "Top of homepage, right half") behind the brand's slanted edge, changing on their own. It fills its
     parent. All motion lives in resources/js/hero-slider.js and stops under reduced motion. Without
     JavaScript the first photo shows. --}}
@php
    $slides = collect($slides)->filter(fn ($b) => $b->imageUrl())->values();
    $many = $slides->count() > 1;
    $effect = array_key_exists($effect, \App\Models\Banner::HERO_EFFECTS) ? $effect : 'cut';
    $seconds = max(3, min(20, (int) $seconds));
    $pad = fn ($n) => str_pad((string) $n, 2, '0', STR_PAD_LEFT);
@endphp
@if ($slides->isNotEmpty())
<div data-hero-slider data-effect="{{ $effect }}" data-seconds="{{ $seconds }}"
     class="pm-hero-slider absolute inset-0"
     role="region" aria-label="Featured" @if ($many) aria-roledescription="carousel" tabindex="0" @endif>

    {{-- On wide screens the photos sit in a slanted frame (the brand's forward cut). --}}
    <div class="pm-hero-cut absolute inset-0">
        <div class="pm-hero-uncut absolute inset-0">
            @foreach ($slides as $i => $b)
                @php
                    $tag = $b->button_url ? 'a' : 'div';
                    $hasWords = $captions && ($b->eyebrow || $b->title || ($b->button_url && $b->button_label));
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
                        <div class="pointer-events-none absolute inset-x-0 bottom-0 h-3/5 bg-gradient-to-t from-black/80 via-black/30 to-transparent" aria-hidden="true"></div>
                        <div class="pm-hero-caption absolute inset-x-0 bottom-0 px-6 text-white sm:px-8 lg:pl-[22%] {{ $many ? 'pb-20 lg:pb-24' : 'pb-6 lg:pb-10' }} [text-shadow:0_1px_2px_rgb(0_0_0/.5)]">
                            @if ($b->eyebrow)
                                <p data-hero-in class="inline-flex items-center gap-3 text-xs font-semibold uppercase tracking-[.2em] text-white/85">
                                    <span class="h-px w-8 bg-accent" aria-hidden="true"></span>{{ $b->eyebrow }}
                                </p>
                            @endif
                            @if ($b->title)
                                <p data-hero-in class="mt-2 max-w-sm text-2xl/8 font-bold tracking-tight">{{ $b->title }}</p>
                            @endif
                            @if ($b->button_url && $b->button_label)
                                <span data-hero-in class="mt-3 inline-flex items-center gap-2 text-sm font-semibold">
                                    {{ $b->button_label }} <x-ui.icon name="arrow-right" class="w-4 h-4 transition-transform duration-300 group-hover:translate-x-1" />
                                </span>
                            @endif
                        </div>
                    @endif
                </{{ $tag }}>
            @endforeach

            {{-- The red band that rides the edge of the forward-cut wipe. --}}
            <div data-hero-band class="pm-hero-band" aria-hidden="true"></div>
        </div>
    </div>
    <span class="pm-hero-edge bg-accent" aria-hidden="true"></span>

    @if ($many)
        <div class="absolute bottom-4 right-4 z-30 flex items-center gap-3 rounded-full bg-black/45 px-3 py-1.5 text-white backdrop-blur-md sm:bottom-6 sm:right-6 lg:right-[max(1.5rem,calc((100vw-80rem)/2+2rem))]">
            <button type="button" data-hero-prev class="pm-tap relative grid h-7 w-7 place-items-center rounded-full transition hover:bg-white/15" aria-label="Previous photo">
                <x-ui.icon name="arrow-left" class="w-4 h-4" />
            </button>
            <div class="flex items-center gap-1.5">
                @foreach ($slides as $i => $b)
                    <button type="button" data-hero-dot class="pm-tap relative h-1.5 w-7 overflow-hidden rounded-full bg-white/30 transition-[width] duration-500 aria-[current=true]:w-12"
                            aria-label="Show photo {{ $i + 1 }}" aria-current="{{ $i === 0 ? 'true' : 'false' }}">
                        <i data-fill class="absolute inset-0 origin-left scale-x-0 bg-white"></i>
                    </button>
                @endforeach
            </div>
            <span data-hero-count class="min-w-[3.25rem] text-center text-xs font-semibold tabular-nums tracking-wider">{{ $pad(1) }} / {{ $pad($slides->count()) }}</span>
            <button type="button" data-hero-next class="pm-tap relative grid h-7 w-7 place-items-center rounded-full transition hover:bg-white/15" aria-label="Next photo">
                <x-ui.icon name="arrow-right" class="w-4 h-4" />
            </button>
        </div>
    @endif
</div>
@endif
