{{-- SEO Center sections --}}
<div class="adm-scroll mb-6 flex items-center gap-1 overflow-x-auto pb-1" role="tablist">
    @foreach (array_filter([['admin.seo.dashboard', 'Dashboard'], ['admin.seo.todo', 'To-Do'], ['admin.seo.keywords', 'Keywords'], ['admin.seo.ranks', 'Rank tracker'], ['admin.seo.pages', 'Pages'], ['admin.seo.guides', 'Guides'], ['admin.seo.listings', 'Listings'], ['admin.seo.health', 'Site health'], ['admin.seo.redirects', 'Redirects'], ['admin.seo.reports', 'Reports'], ['admin.seo.school', 'School'], ['admin.seo.index', 'Setup']], fn ($t) => \Illuminate\Support\Facades\Route::has($t[0])) as [$r, $label])
        <a href="{{ route($r) }}" role="tab" aria-selected="{{ request()->routeIs($r, $r.'.*') ? 'true' : 'false' }}" @class(['adm-tab', 'is-active' => request()->routeIs($r, $r.'.*')])>{{ $label }}</a>
    @endforeach
</div>
