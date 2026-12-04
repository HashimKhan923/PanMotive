{{-- Ask for the (self-hosted) Latin font file straight away instead of after the stylesheet is read. --}}
@php
    try {
        $pmFontUrl = \Illuminate\Support\Facades\Vite::asset('node_modules/@fontsource-variable/inter/files/inter-latin-wght-normal.woff2');
    } catch (\Throwable $e) {
        $pmFontUrl = null;
    }
@endphp
@if ($pmFontUrl)
    <link rel="preload" href="{{ $pmFontUrl }}" as="font" type="font/woff2" crossorigin>
@endif
