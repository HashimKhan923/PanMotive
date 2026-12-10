@props(['buttons', 'dark' => false])
{{-- The still half of the homepage hero: badge, headline, text, vehicle finder, buttons, ticks.
     Words come from Admin → Content → Homepage. `dark` = sitting on the charcoal hero panel. --}}
@php
    $p = fn ($key) => config("marketplace.platform.{$key}");
    $muted = $dark ? 'text-white/75' : 'text-muted';
    $tick = $dark ? 'text-accent' : 'text-fg';
@endphp
<span class="pill w-fit {{ $dark ? '!bg-white/10 !text-white/85 ring-1 ring-white/15' : '!bg-surface !text-muted ring-1 ring-line' }}">
    <x-ui.icon name="sparkles" class="w-4 h-4 {{ $dark ? 'text-white' : 'text-fg' }}" /> {{ $p('hero_badge') }}
</span>
<h1 class="mt-5 text-4xl/[1.1] font-bold sm:text-5xl/[1.08] {{ $dark ? 'text-white' : 'lg:text-6xl/[1.08]' }}" data-split>
    {{-- Line 1, then line 2 (or the red words) on a new line. Big type, so brand red reads fine on charcoal. --}}
    {{ $p('hero_line_1') }}@if (filled($p('hero_line_2')) || filled($p('hero_accent')))<br>@endif{{ $p('hero_line_2') }} <span class="{{ $dark ? 'text-[rgb(var(--c-accent))]' : 'pm-gradient-text' }}">{{ $p('hero_accent') }}</span>
</h1>
<p class="mt-5 text-lg {{ $dark ? 'max-w-xl' : 'max-w-md' }} {{ $muted }}">
    {{ $p('hero_text') }}
</p>

<div id="garage" class="{{ $dark ? 'mt-6' : 'mt-8' }} scroll-mt-24 rounded-2xl p-2 ring-1 {{ $dark ? 'bg-surface ring-white/10 shadow-[0_24px_60px_-28px_rgb(0_0_0/.7)]' : 'bg-surface/80 ring-line shadow-[0_24px_60px_-28px_rgb(23_24_29/.45)] backdrop-blur-xl' }}">
    @livewire('storefront.vehicle-selector')
</div>

@if (collect($buttons)->isNotEmpty())
    <div class="mt-5 flex flex-wrap gap-3">
        @foreach ($buttons as $n => $btn)
            @php
                $class = match (true) {
                    $dark && $n === 0 => 'btn-accent',
                    $dark => 'btn border border-white/30 text-white hover:bg-white/10',
                    $n === 0 => 'btn-outline',
                    default => 'btn-outline !bg-surface/70 backdrop-blur',
                };
            @endphp
            <a href="{{ $btn['url'] }}" @if (str_starts_with($btn['url'], 'http')) rel="noopener" @endif data-magnetic
               class="{{ $class }} group">{{ $btn['label'] }} @if ($n === 0)<x-ui.icon name="arrow-right" class="w-4 h-4 transition-transform duration-300 group-hover:translate-x-1" />@endif</a>
        @endforeach
    </div>
@endif

<div class="{{ $dark ? 'mt-5 gap-x-5 lg:[@media(max-height:700px)]:hidden' : 'mt-6 gap-x-6' }} flex flex-wrap items-center gap-y-2 text-sm {{ $muted }}">
    @foreach (['hero_point_1', 'hero_point_2', 'hero_point_3'] as $point)
        @if (filled($p($point)))
            <span class="inline-flex items-center gap-1.5"><x-ui.icon name="check" class="w-4 h-4 {{ $tick }}" /> {{ $p($point) }}</span>
        @endif
    @endforeach
</div>
