@extends('layouts.storefront')

@section('title', 'Car Parts Guides & How-Tos | '.config('app.name'))
@section('meta_description', 'Plain-English guides for car owners: how to choose, fit and install parts, what fits your vehicle, and what to check before you buy.')

@section('content')
@include('storefront.phone.guides.index')
<div class="hidden md:block container-x py-8 lg:py-12">
    <h1 class="text-2xl font-bold sm:text-3xl" data-reveal>Guides &amp; how-tos</h1>
    <p class="mt-2 max-w-2xl text-sm text-muted" data-reveal>Plain-English help for car owners: choosing the right part, checking fitment and installing it yourself.</p>

    @if ($guides->isEmpty())
        <div class="mt-10 card grid place-items-center p-16 text-center">
            <x-ui.icon name="list" class="w-12 h-12 text-muted" />
            <p class="mt-4 text-lg font-semibold">Guides are on the way</p>
            <a href="{{ route('products.index') }}" class="btn-accent mt-6">Browse parts</a>
        </div>
    @else
        <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3" data-reveal-group>
            @foreach ($guides as $g)
                <a href="{{ route('guides.show', $g->slug) }}" class="card group block overflow-hidden transition hover:-translate-y-0.5">
                    @if ($g->coverUrl())
                        <img src="{{ $g->coverUrl() }}" alt="{{ $g->title }}" loading="lazy" class="aspect-[16/9] w-full object-cover">
                    @else
                        <div class="grid aspect-[16/9] place-items-center bg-surface-2"><x-ui.icon name="list" class="w-10 h-10 text-muted" /></div>
                    @endif
                    <div class="p-5">
                        <h2 class="font-semibold group-hover:text-accent">{{ $g->title }}</h2>
                        @if ($g->excerpt)<p class="mt-2 line-clamp-3 text-sm text-muted">{{ $g->excerpt }}</p>@endif
                        <p class="mt-3 text-xs text-muted">{{ $g->published_at->format('M j, Y') }} · {{ $g->readingMinutes() }} min read</p>
                    </div>
                </a>
            @endforeach
        </div>
        <div class="mt-10">{{ $guides->links() }}</div>
    @endif
</div>
@endsection
