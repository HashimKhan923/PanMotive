@props(['content'])
@php
    $content = (string) ($content ?? '');
    $isHtml = (bool) preg_match('/<[a-z][^>]*>/i', $content);
@endphp
@if ($content !== '')
    <div {{ $attributes->class(['prose-pm']) }}>
        @if ($isHtml)
            {{-- Sanitized at write time AND again here (defence in depth: any path that skipped it is still safe). --}}
            {!! app(\App\Support\Html\DescriptionSanitizer::class)->sanitize($content, 500000) !!}
        @else
            {!! nl2br(e($content)) !!}
        @endif
    </div>
@endif
