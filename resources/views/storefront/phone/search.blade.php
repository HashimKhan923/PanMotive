@extends('layouts.storefront')

@section('title', 'Search | ' . config('app.name'))

@section('content')
{{-- The app's Search tab (mobile/src/app/(tabs)/search.tsx): a big search box with live suggestions,
     quick cards, recent searches and every category. Uses the website's own suggest endpoint. --}}
<div class="pa-gutter pt-2" x-data="phoneSearch(@js(route('search.suggest')), @js(route('products.index')))">
    <h1 class="pa-h1">Search</h1>
    <form action="{{ route('products.index') }}" method="get" @submit="remember(q)"
          class="mt-3 flex h-[52px] items-center gap-2.5 rounded-2xl border-[1.5px] bg-surface px-3.5"
          :class="q ? 'border-[#E51B2B]' : 'border-line'">
        <x-ui.icon name="search" class="h-5 w-5 shrink-0 text-muted" />
        <input type="search" name="q" style="-webkit-appearance:none;appearance:none" x-model="q" @input.debounce.220ms="suggest()" autocomplete="off" autocorrect="off" enterkeyhint="search"
               placeholder="Parts, vehicles or part numbers" aria-label="Search parts"
               class="h-full min-w-0 flex-1 border-0 bg-transparent p-0 text-[16px] text-fg placeholder:text-muted focus:outline-none focus:ring-0">
        <button type="button" x-show="q" x-cloak @click="q = ''; results = null" class="p-1 text-muted" aria-label="Clear search">
            <x-ui.icon name="x" class="h-[18px] w-[18px]" />
        </button>
    </form>

    {{-- Typing: suggestions --}}
    <div x-show="q.trim().length >= 2" x-cloak class="pt-4">
        <p class="pa-small pa-muted mb-2" x-show="results?.vehicle" x-text="`Checking fit for your ${results?.vehicle}`"></p>
        <template x-for="p in (results?.products || [])" :key="p.url">
            <a :href="p.url" class="flex items-center gap-3 border-b border-line py-2.5">
                <img :src="p.image || ''" alt="" class="h-[52px] w-[52px] shrink-0 rounded-[10px] bg-surface-2 object-cover">
                <span class="min-w-0 flex-1">
                    <span class="pa-small-s line-clamp-2" x-text="p.title"></span>
                    <span class="mt-[3px] flex items-center gap-2">
                        <span class="pa-small-s" x-text="p.price"></span>
                        <span x-show="p.fits" class="inline-flex items-center gap-0.5 text-[11px] text-success"><x-ui.icon name="check" class="h-3.5 w-3.5" /> Fits</span>
                        <span x-show="!p.stock" class="text-[11px] text-[#E51B2B]">Out of stock</span>
                    </span>
                </span>
            </a>
        </template>
        <template x-for="c in [...(results?.categories || []), ...(results?.brands || [])]" :key="c.url">
            <a :href="c.url" class="flex items-center gap-3 border-b border-line py-2.5">
                <span class="grid h-[52px] w-[52px] place-items-center rounded-[10px] bg-surface-2"><x-ui.icon name="grid" class="h-5 w-5" /></span>
                <span class="pa-small-s flex-1" x-text="c.name"></span>
            </a>
        </template>
        <a :href="`{{ route('products.index') }}?q=${encodeURIComponent(q.trim())}`" @click="remember(q)" class="mt-3 flex items-center gap-2.5 rounded-xl bg-surface-2 p-3.5">
            <x-ui.icon name="search" class="h-[18px] w-[18px]" />
            <span class="pa-body-s flex-1" x-text="`See all results for &quot;${q.trim()}&quot;`"></span>
            <x-ui.icon name="arrow-right" class="h-[18px] w-[18px]" />
        </a>
    </div>

    {{-- Not typing: quick cards, recent, categories --}}
    <div x-show="q.trim().length < 2" class="pt-4">
        <div class="flex gap-2.5">
            <a href="{{ $vehicle ? route('products.index', ['vehicleId' => $vehicle['id']]) : route('find-parts') }}" class="flex-1 rounded-2xl border border-line bg-surface p-3.5">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-[#E51B2B]"><x-ui.icon name="vehicle" class="h-5 w-5 text-white" /></span>
                <p class="pa-body-s mt-2.5">{{ $vehicle ? 'Shop my vehicle' : 'Add vehicle' }}</p>
                <p class="pa-small pa-muted truncate">{{ $vehicle['label'] ?? 'Parts that fit' }}</p>
            </a>
            <a href="{{ route('find-parts') }}" class="flex-1 rounded-2xl border border-line bg-surface p-3.5">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-[#E51B2B]"><x-ui.icon name="search" class="h-5 w-5 text-white" /></span>
                <p class="pa-body-s mt-2.5">Find by VIN</p>
                <p class="pa-small pa-muted truncate">Or year, make, model</p>
            </a>
        </div>

        <template x-if="recent.length">
            <div>
                <div class="mb-2.5 mt-[26px] flex items-center justify-between">
                    <h2 class="pa-h3">Recent</h2>
                    <button type="button" @click="clear()" class="pa-small-s pa-muted">Clear</button>
                </div>
                <div class="flex flex-wrap gap-2">
                    <template x-for="s in recent" :key="s">
                        <a :href="`{{ route('products.index') }}?q=${encodeURIComponent(s)}`" class="inline-flex h-9 items-center gap-1.5 rounded-full border border-line px-3">
                            <x-ui.icon name="clock" class="h-3.5 w-3.5 text-muted" /><span class="pa-small-s" x-text="s"></span>
                        </a>
                    </template>
                </div>
            </div>
        </template>

        <div class="mb-2.5 mt-[26px]"><h2 class="pa-h3">Shop by category</h2></div>
        @foreach ($categories as $cat)
            <a href="{{ route('products.index', ['category' => $cat->slug]) }}" class="flex items-center gap-3 border-b border-line py-2.5">
                <span class="pa-cat-icon"><x-ui.icon :name="$cat->iconName()" class="h-5 w-5" /></span>
                <span class="pa-body-s flex-1">{{ $cat->name }}</span>
                @isset($cat->listings_count)<span class="pa-small pa-muted">{{ $cat->listings_count }}</span>@endisset
                <x-ui.icon name="chevron-right" class="h-[18px] w-[18px] text-muted" />
            </a>
        @endforeach
    </div>
</div>
@endsection
