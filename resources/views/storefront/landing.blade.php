@extends('layouts.storefront')

@section('title', $content['title'].' | '.config('app.name'))
@section('meta_description', $content['description'])

@section('content')
<div class="container-x py-8 lg:py-12">
    <nav aria-label="Breadcrumb" class="text-xs text-muted">
        <ol class="flex flex-wrap items-center gap-1.5">
            @foreach ($crumbs as $i => [$label, $url])
                <li class="flex items-center gap-1.5">
                    @if ($i > 0)<span aria-hidden="true">/</span>@endif
                    @if ($loop->last)<span class="font-medium text-fg" aria-current="page">{{ $label }}</span>
                    @else<a href="{{ $url }}" class="hover:text-accent">{{ $label }}</a>@endif
                </li>
            @endforeach
        </ol>
    </nav>

    <h1 class="mt-3 text-2xl font-bold sm:text-3xl" data-reveal>{{ $content['heading'] }}</h1>
    <div class="mt-3 max-w-3xl space-y-3 text-sm/relaxed text-muted" data-reveal>
        @foreach (\App\Models\SeoPage::paragraphs($content['intro']) as $p)
            <p>{{ $p }}</p>
        @endforeach
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-2 text-sm" data-reveal>
        <span class="pill !bg-surface-2 !text-fg tabular-nums">{{ number_format($stats['count']) }} {{ \Illuminate\Support\Str::plural('part', $stats['count']) }}</span>
        @if ($landing->isVehicle())
            <span class="pill !bg-surface-2 !text-fg"><x-ui.icon name="check" class="w-4 h-4" /> Fits the {{ $landing->vehicle() }}</span>
        @endif
        <a href="{{ route('fit-guarantee') }}" class="pill !bg-surface-2 !text-fg hover:!text-accent"><x-ui.icon name="shield" class="w-4 h-4" /> Fit Guarantee</a>
        <a href="{{ $filterUrl }}" class="btn-ghost btn-sm ml-auto"><x-ui.icon name="filter" class="w-4 h-4" /> Filter &amp; sort</a>
    </div>

    @foreach ($groups as $group)
        <section class="mt-6" x-data="{ all: false }" data-reveal>
            <h2 class="text-sm font-semibold">{{ $group['title'] }}</h2>
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach ($group['links'] as $link)
                    <a href="{{ $link['url'] }}" @if ($loop->index >= 14) x-show="all" x-cloak @endif
                       class="rounded-lg border border-line px-2.5 py-1 text-xs font-medium transition hover:border-fg/30 hover:text-accent">
                        {{ $link['label'] }} <span class="tabular-nums opacity-70">{{ $link['count'] }}</span>
                    </a>
                @endforeach
                @if (count($group['links']) > 14)
                    <button type="button" x-show="!all" @click="all = true" class="rounded-lg px-2.5 py-1 text-xs font-semibold text-accent hover:underline">Show all {{ count($group['links']) }}</button>
                @endif
            </div>
        </section>
    @endforeach

    <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4" data-reveal-group>
        @foreach ($products as $product)
            <x-product-card :product="$product" />
        @endforeach
    </div>

    <div class="mt-10">{{ $products->links() }}</div>
</div>
@endsection
