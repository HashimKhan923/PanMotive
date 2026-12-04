{{-- Search engines & social apps: canonical address, index rule, share preview, ownership checks, structured data.
     Filled per page through App\Support\Seo\Seo::page(); safe defaults otherwise. --}}
@php
    $seo = \App\Support\Seo\Seo::page();
    $clean = fn ($v) => trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $v), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    $seoTitle = $clean($__env->yieldContent('title')) ?: $clean($pageTitle ?? '') ?: config('app.name').' — Auto Parts for Every Vehicle';
    $seoDescription = $clean($__env->yieldContent('meta_description')) ?: $clean($pageDescription ?? '')
        ?: 'Find parts and accessories for your vehicle. Panmotive is an automotive marketplace with independent sellers across the US.';
    $seoImage = $seo->resolvedImage();
    $seoCanonical = $seo->resolvedCanonical();
@endphp
<link rel="canonical" href="{{ $seoCanonical }}">
<meta name="robots" content="{{ $seo->resolvedRobots() }}">
<meta property="og:site_name" content="{{ config('seo.org_name') ?: config('app.name') }}">
<meta property="og:type" content="{{ $seo->resolvedType() }}">
<meta property="og:title" content="{{ \Illuminate\Support\Str::limit($seoTitle, 95) }}">
<meta property="og:description" content="{{ \Illuminate\Support\Str::limit($seoDescription, 200) }}">
<meta property="og:url" content="{{ $seoCanonical }}">
<meta property="og:locale" content="en_US">
@if ($seoImage)
    <meta property="og:image" content="{{ $seoImage }}">
@endif
<meta name="twitter:card" content="{{ $seoImage ? 'summary_large_image' : 'summary' }}">
<meta name="twitter:title" content="{{ \Illuminate\Support\Str::limit($seoTitle, 70) }}">
<meta name="twitter:description" content="{{ \Illuminate\Support\Str::limit($seoDescription, 200) }}">
@if ($seoImage)
    <meta name="twitter:image" content="{{ $seoImage }}">
@endif
@if (config('seo.google_verification'))
    <meta name="google-site-verification" content="{{ config('seo.google_verification') }}">
@endif
@if (config('seo.bing_verification'))
    <meta name="msvalidate.01" content="{{ config('seo.bing_verification') }}">
@endif
@foreach ($seo->resolvedSchemas() as $schema)
    <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endforeach
