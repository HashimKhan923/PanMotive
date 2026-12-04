{{-- SEO Center sections --}}
<div class="adm-scroll mb-6 flex items-center gap-1 overflow-x-auto pb-1" role="tablist">
    @foreach ([['admin.seo.dashboard', 'Dashboard'], ['admin.seo.health', 'Site health'], ['admin.seo.listings', 'Listings'], ['admin.seo.index', 'Setup']] as [$r, $label])
        <a href="{{ route($r) }}" role="tab" aria-selected="{{ request()->routeIs($r) ? 'true' : 'false' }}" @class(['adm-tab', 'is-active' => request()->routeIs($r)])>{{ $label }}</a>
    @endforeach
</div>
