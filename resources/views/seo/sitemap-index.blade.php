{{-- Split on purpose: with PHP's short_open_tag On, a literal open tag in this file is read as PHP code and crashes the page. --}}
{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>'."\n" !!}
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach ($parts as $loc)
    <sitemap>
        <loc>{{ $loc }}</loc>
        <lastmod>{{ $lastmod }}</lastmod>
    </sitemap>
@endforeach
</sitemapindex>
