@props(['title', 'subtitle' => null, 'action' => null, 'href' => null])
{{-- The app's section heading (mobile/src/ui/Section.tsx SectionTitle): red forward-cut bar, title, link. --}}
<div class="pa-sec-head">
    <div class="min-w-0 flex-1">
        <div class="pa-cutbar"></div>
        <h2 class="pa-h2">{{ $title }}</h2>
        @if ($subtitle)
            <p class="pa-small pa-muted mt-0.5">{{ $subtitle }}</p>
        @endif
    </div>
    @if ($action && $href)
        <a href="{{ $href }}" class="pa-action">{{ $action }} <x-ui.icon name="arrow-right" class="h-4 w-4" /></a>
    @endif
</div>
