{{-- The app's shop screen (mobile/src/app/shop.tsx): search bar, title + count, Sort and Filters sheets, removable
     chips and a 2-column grid. Same ShopQuery and the same card data as the app's /api/shop/v1/products.
     Filters are plain links (the URL is the state), so it works without JavaScript and every result page is shareable.
     A filter link carries sheet=filters so the sheet stays open after the tap, like the app. --}}
@php
    $keys = ['q', 'category', 'brand', 'condition', 'make', 'model', 'vehicleId', 'sort'];
    $f = collect($keys)->mapWithKeys(fn ($k) => [$k => trim((string) request()->query($k, ''))])->all();
    $search = \App\Services\Search\ShopQuery::make($f);
    $results = $search->results(24, max(1, (int) request()->query('page', 1)));
    $results->getCollection()->loadCount('activeVariants');
    $present = new \App\Http\Resources\Shop\ShopPresenter;
    $cards = $present->cards($results->getCollection());
    $total = $results->total();
    $next = $results->hasMorePages() ? request()->fullUrlWithQuery(['page' => $results->currentPage() + 1, 'sheet' => null]) : null;

    $selCat = $search->selectedCategory();
    $selBrand = $f['brand'] !== '' ? \App\Models\Brand::where('slug', $f['brand'])->first(['name', 'slug']) : null;
    $title = $selCat?->name ?? $selBrand?->name ?? ($f['q'] !== '' ? '"' . $f['q'] . '"' : 'All parts');
    $vehicle = app(\App\Services\GarageService::class)->current();

    // A link to this page with some filters changed ($keep = true keeps the filter sheet open).
    $url = function (array $patch, bool $keep = false) use ($f) {
        $q = array_filter(array_merge($f, $patch), fn ($v) => $v !== '' && $v !== null);
        if ($keep) {
            $q['sheet'] = 'filters';
        }

        return route('products.index', $q);
    };

    $chips = [];
    if ($f['q'] !== '') $chips[] = ['"' . $f['q'] . '"', ['q' => '']];
    if ($f['category'] !== '') $chips[] = [$selCat?->name ?? $f['category'], ['category' => '']];
    if ($f['brand'] !== '') $chips[] = [$selBrand?->name ?? $f['brand'], ['brand' => '']];
    if ($f['condition'] !== '') $chips[] = [ucfirst(str_replace('_', ' ', $f['condition'])), ['condition' => '']];
    if ($f['make'] !== '') $chips[] = [trim($f['make'] . ' ' . $f['model']), ['make' => '', 'model' => '']];
    if ($f['vehicleId'] !== '') $chips[] = [$vehicle && (string) $vehicle['id'] === $f['vehicleId'] ? 'Fits ' . $vehicle['label'] : 'Selected vehicle', ['vehicleId' => '']];

    $sorts = ['' => 'Best match', 'newest' => 'Newest', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low'];
    $tree = $search->categoryTree();
    $conditions = $search->conditionCounts();
    $brandCounts = $search->brandCounts();
    $brands = \App\Models\Brand::orderBy('name')->get(['id', 'name', 'slug'])
        ->map(fn ($b) => ['name' => $b->name, 'slug' => $b->slug, 'count' => (int) ($brandCounts[$b->id] ?? 0)])
        ->filter(fn ($b) => $b['count'] > 0 || $b['slug'] === $f['brand'])->values();
@endphp

<div class="md:hidden" x-data="{ sheet: @js(in_array(request()->query('sheet'), ['filters', 'sort'], true) ? request()->query('sheet') : null) }"
     x-effect="document.documentElement.style.overflow = sheet ? 'hidden' : ''">
    {{-- Search bar --}}
    <div class="flex items-center gap-1.5 px-2 py-1.5">
        <button type="button" class="pa-iconbtn h-11 w-11" aria-label="Back"
                onclick="if (history.length > 1 && document.referrer.indexOf(location.host) !== -1) history.back(); else location.href = '{{ route('phone.search') }}'">
            <x-ui.icon name="arrow-left" class="h-[22px] w-[22px]" />
        </button>
        <form action="{{ route('products.index') }}" method="get" class="mr-2 flex h-[46px] flex-1 items-center gap-2 rounded-full border border-line bg-surface px-3.5" x-data="{ t: @js($f['q']) }"
              @submit="pmRememberSearch(t)">
            @foreach (array_diff_key($f, ['q' => 1]) as $k => $v)
                @if ($v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <x-ui.icon name="search" class="h-[18px] w-[18px] shrink-0 text-muted" />
            <input type="search" name="q" x-model="t" enterkeyhint="search" placeholder="Search parts, vehicles, part numbers" aria-label="Search parts"
                   class="h-full min-w-0 flex-1 border-0 bg-transparent p-0 text-[15px] text-fg placeholder:text-muted focus:outline-none focus:ring-0">
            <button type="button" x-show="t" x-cloak @click="t = ''; $nextTick(() => $el.form.q.focus())" class="p-1 text-muted" aria-label="Clear search"><x-ui.icon name="x" class="h-4 w-4" /></button>
        </form>
    </div>

    {{-- Title, count, sort + filters --}}
    <div class="flex items-center gap-2 px-4 pt-2">
        <div class="min-w-0 flex-1">
            <h1 class="pa-h2 truncate">{{ $title }}</h1>
            <p class="pa-small pa-muted">{{ number_format($total) }} {{ $total === 1 ? 'result' : 'results' }}</p>
        </div>
        <button type="button" class="pa-pillbtn" @click="sheet = 'sort'" aria-label="Sort"><x-ui.icon name="list" class="h-4 w-4" /><span class="pa-small-s">Sort</span></button>
        <button type="button" class="pa-pillbtn" @click="sheet = 'filters'" aria-label="Filters">
            <x-ui.icon name="filter" class="h-4 w-4" /><span class="pa-small-s">Filters</span>
            @if ($chips)<span class="pa-count">{{ count($chips) }}</span>@endif
        </button>
    </div>

    {{-- Removable chips + "Fits my vehicle" --}}
    @if ($chips || ($vehicle && $f['vehicleId'] === ''))
        <div class="pa-chips">
            @if ($vehicle && $f['vehicleId'] === '')
                <a href="{{ $url(['vehicleId' => (string) $vehicle['id'], 'page' => null]) }}" class="pa-chip border-[#E51B2B]"><x-ui.icon name="vehicle" class="h-4 w-4" /><span class="pa-small-s">Fits my {{ $vehicle['model'] ?? 'vehicle' }}</span></a>
            @endif
            @foreach ($chips as [$label, $patch])
                <a href="{{ $url($patch) }}" class="pa-chip pa-chip-on" aria-label="Remove {{ $label }}"><span class="pa-small-s">{{ $label }}</span><x-ui.icon name="x" class="h-3.5 w-3.5" /></a>
            @endforeach
        </div>
    @else
        <div class="h-3"></div>
    @endif

    @if ($search->fallbackNotice)
        <div class="mx-4 mb-2.5 flex items-center gap-2 rounded-xl bg-surface-2 p-2.5"><x-ui.icon name="sparkles" class="h-4 w-4" /><span class="pa-small flex-1">{{ $search->fallbackNotice }}</span></div>
    @endif

    @if (empty($cards))
        <div class="pa-empty">
            <span class="pa-empty-icon"><x-ui.icon name="search" class="h-8 w-8" /></span>
            <p class="pa-h3 mt-4">No parts found</p>
            <p class="pa-small pa-muted mt-1 max-w-[280px]">Try fewer words, a part number, or remove a filter.</p>
            @if ($chips)
                <a href="{{ route('products.index', array_filter(['sort' => $f['sort']])) }}" class="pa-btn pa-btn-outline mt-4">Clear filters</a>
            @endif
        </div>
    @else
        <x-phone.grid :products="$cards" :next="$next" />
    @endif

    {{-- Sort sheet --}}
    <div class="pa-sheet-wrap" x-show="sheet === 'sort'" x-cloak @keydown.escape.window="sheet = null">
        <div class="pa-sheet-backdrop" @click="sheet = null" x-show="sheet === 'sort'" x-transition.opacity></div>
        <div class="pa-sheet" role="dialog" aria-label="Sort by" x-show="sheet === 'sort'"
             x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
             x-transition:leave="transition duration-200 ease-in" x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full">
            <span class="pa-sheet-grab"></span>
            <p class="pa-h3 px-4 pb-3">Sort by</p>
            <div class="flex flex-col gap-2 px-4 pb-4">
                @foreach ($sorts as $key => $label)
                    <a href="{{ $url(['sort' => $key, 'page' => null]) }}" class="pa-option {{ $f['sort'] === $key ? 'is-on' : '' }}">
                        <span class="pa-body-s">{{ $label }}</span>@if ($f['sort'] === $key)<x-ui.icon name="check" class="h-[18px] w-[18px]" />@endif
                    </a>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Filters sheet --}}
    <div class="pa-sheet-wrap" x-show="sheet === 'filters'" x-cloak @keydown.escape.window="sheet = null">
        <div class="pa-sheet-backdrop" @click="sheet = null" x-show="sheet === 'filters'" x-transition.opacity></div>
        <div class="pa-sheet flex max-h-[88vh] flex-col" role="dialog" aria-label="Filters" x-show="sheet === 'filters'"
             x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
             x-transition:leave="transition duration-200 ease-in" x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full">
            <span class="pa-sheet-grab"></span>
            <p class="pa-h3 px-4 pb-3">Filters</p>
            <div class="flex-1 overflow-y-auto px-4 pb-4">
                @if ($vehicle)
                    <a href="{{ $url(['vehicleId' => $f['vehicleId'] !== '' ? '' : (string) $vehicle['id'], 'page' => null], true) }}" class="pa-option {{ $f['vehicleId'] !== '' ? 'is-on' : '' }}">
                        <span class="flex-1"><span class="pa-body-s block">Fits my vehicle</span><span class="pa-small pa-muted block">{{ $vehicle['label'] }}</span></span>
                        <span class="pa-toggle {{ $f['vehicleId'] !== '' ? 'is-on' : '' }}"><i></i></span>
                    </a>
                @else
                    <a href="{{ route('find-parts') }}" class="pa-btn pa-btn-outline w-full gap-2"><x-ui.icon name="vehicle" class="h-4 w-4" /> Add your vehicle to filter by fit</a>
                @endif

                <p class="pa-small-s mb-2.5 mt-5">Category</p>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ $url(['category' => '', 'page' => null], true) }}" class="pa-fchip {{ $f['category'] === '' ? 'is-on' : '' }}"><span class="pa-small-s">All</span></a>
                    @foreach ($tree as $cat)
                        @php($c = $present->category($cat))
                        <a href="{{ $url(['category' => $c['slug'], 'page' => null], true) }}" class="pa-fchip {{ $f['category'] === $c['slug'] ? 'is-on' : '' }} {{ $c['count'] === 0 && $f['category'] !== $c['slug'] ? 'is-off' : '' }}">
                            <span class="pa-small-s">{{ $c['name'] }}</span>@if ($c['count'] !== null)<span class="pa-small pa-muted text-[11px]">{{ $c['count'] }}</span>@endif
                        </a>
                        @foreach ($c['children'] as $k)
                            <a href="{{ $url(['category' => $k['slug'], 'page' => null], true) }}" class="pa-fchip ml-2 {{ $f['category'] === $k['slug'] ? 'is-on' : '' }} {{ $k['count'] === 0 && $f['category'] !== $k['slug'] ? 'is-off' : '' }}">
                                <span class="pa-small-s">{{ $k['name'] }}</span><span class="pa-small pa-muted text-[11px]">{{ $k['count'] }}</span>
                            </a>
                        @endforeach
                    @endforeach
                </div>

                @if ($brands->isNotEmpty())
                    <p class="pa-small-s mb-2.5 mt-5">Brand</p>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ $url(['brand' => '', 'page' => null], true) }}" class="pa-fchip {{ $f['brand'] === '' ? 'is-on' : '' }}"><span class="pa-small-s">Any</span></a>
                        @foreach ($brands as $b)
                            <a href="{{ $url(['brand' => $b['slug'], 'page' => null], true) }}" class="pa-fchip {{ $f['brand'] === $b['slug'] ? 'is-on' : '' }}"><span class="pa-small-s">{{ $b['name'] }}</span><span class="pa-small pa-muted text-[11px]">{{ $b['count'] }}</span></a>
                        @endforeach
                    </div>
                @endif

                <p class="pa-small-s mb-2.5 mt-5">Condition</p>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ $url(['condition' => '', 'page' => null], true) }}" class="pa-fchip {{ $f['condition'] === '' ? 'is-on' : '' }}"><span class="pa-small-s">Any</span></a>
                    @foreach (['new' => 'New', 'open_box' => 'Open box', 'used' => 'Used', 'refurbished' => 'Refurbished'] as $k => $label)
                        @php($n = (int) ($conditions[$k] ?? 0))
                        <a href="{{ $url(['condition' => $k, 'page' => null], true) }}" class="pa-fchip {{ $f['condition'] === $k ? 'is-on' : '' }} {{ $n === 0 && $f['condition'] !== $k ? 'is-off' : '' }}"><span class="pa-small-s">{{ $label }}</span><span class="pa-small pa-muted text-[11px]">{{ $n }}</span></a>
                    @endforeach
                </div>
            </div>
            <div class="flex gap-2.5 border-t border-line p-4 pb-[max(env(safe-area-inset-bottom),16px)]">
                <a href="{{ $url(['category' => '', 'brand' => '', 'condition' => '', 'make' => '', 'model' => '', 'vehicleId' => '', 'page' => null], true) }}" class="pa-btn pa-btn-outline flex-1">Clear all</a>
                <button type="button" class="pa-btn pa-btn-primary flex-[1.6]" @click="sheet = null; const u = new URL(location.href); u.searchParams.delete('sheet'); history.replaceState(null, '', u)">Show {{ number_format($total) }} results</button>
            </div>
        </div>
    </div>
</div>
