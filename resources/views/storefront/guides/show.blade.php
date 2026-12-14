@extends('layouts.storefront')

@section('title', ($guide->seo_title ?: $guide->title).' | '.config('app.name'))
@section('meta_description', $guide->excerpt ?: \Illuminate\Support\Str::limit($guide->plainText(), 155))

@section('content')
@include('storefront.phone.guides.show')
<article class="hidden md:block container-x py-8 lg:py-12">
    <nav aria-label="Breadcrumb" class="text-xs text-muted">
        <a href="{{ route('home') }}" class="hover:text-accent">Home</a> <span aria-hidden="true">/</span>
        <a href="{{ route('guides.index') }}" class="hover:text-accent">Guides</a>
    </nav>

    <div class="mx-auto max-w-3xl">
        <h1 class="mt-3 text-2xl/tight font-bold sm:text-4xl/tight" data-reveal>{{ $guide->title }}</h1>
        <p class="mt-3 text-sm text-muted" data-reveal>
            By the {{ config('seo.org_name') ?: config('app.name') }} team ·
            @if ($guide->published_at){{ $guide->published_at->format('M j, Y') }} · @endif
            {{ $guide->readingMinutes() }} min read
        </p>
        @if ($guide->coverUrl())
            <img src="{{ $guide->coverUrl() }}" alt="{{ $guide->title }}" fetchpriority="high" class="mt-6 aspect-[16/9] w-full rounded-2xl object-cover" data-reveal>
        @endif

        @if (count($toc) >= 3)
            <nav class="mt-8 rounded-2xl border border-line p-5" aria-label="In this guide">
                <p class="text-sm font-semibold">In this guide</p>
                <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm">
                    @foreach ($toc as $t)<li><a href="#{{ $t['id'] }}" class="text-muted hover:text-accent">{{ $t['text'] }}</a></li>@endforeach
                </ol>
            </nav>
        @endif

        <div class="prose-pm mt-8">{!! $body !!}</div>{{-- sanitised in GuideController::bodyWithToc --}}

        <aside class="mt-10 flex flex-wrap items-center gap-3 rounded-2xl bg-surface-2 p-5 text-sm">
            <x-ui.icon name="shield" class="w-5 h-5 shrink-0" />
            <p class="flex-1">Every part on Panmotive shows the vehicles it fits. If a part listed for your car doesn't fit, the <a href="{{ route('fit-guarantee') }}" class="font-semibold text-accent hover:underline">Fit Guarantee</a> has you covered.</p>
        </aside>
    </div>

    @if ($parts->isNotEmpty())
        <section class="mt-12" data-reveal>
            <div class="flex flex-wrap items-end justify-between gap-3">
                <h2 class="text-xl font-bold">Shop {{ $landing->keyword() }}</h2>
                <a href="{{ $landing->url() }}" class="text-sm font-semibold text-accent hover:underline">See all</a>
            </div>
            <div class="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-4" data-reveal-group>
                @foreach ($parts as $product)
                    <x-product-card :product="$product" />
                @endforeach
            </div>
        </section>
    @endif

    @if ($related->isNotEmpty())
        <section class="mt-12">
            <h2 class="text-xl font-bold">More guides</h2>
            <div class="mt-5 grid gap-5 sm:grid-cols-3">
                @foreach ($related as $g)
                    <a href="{{ route('guides.show', $g->slug) }}" class="card block p-5 hover:text-accent">
                        <p class="font-semibold">{{ $g->title }}</p>
                        <p class="mt-1 text-xs text-muted">{{ $g->readingMinutes() }} min read</p>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
</article>
@endsection
