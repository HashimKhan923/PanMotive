@extends('layouts.admin')

@section('title', 'SEO · Keywords')

@section('content')
@php
    $pageLink = fn ($page) => $page ? '<a href="'.e(route('admin.seo.pages.edit', ['path' => $page['path']])).'" class="text-xs font-medium text-accent hover:underline" title="'.e($page['path']).'">'.e(\Illuminate\Support\Str::limit($page['label'], 40)).'</a>' : '<span class="text-xs text-muted">No page yet</span>';
@endphp
<x-admin.header title="SEO · Keywords" subtitle="The exact words people use to look for parts: on Panmotive's own search box and on Google. Each one shows the Panmotive page that should win it.">
    <div class="flex rounded-xl border border-line bg-surface p-1" role="group" aria-label="Date range">
        @foreach ([7 => '7 days', 28 => '28 days', 90 => '3 months'] as $value => $label)
            <a href="{{ route('admin.seo.keywords', ['days' => $value]) }}" @class(['adm-tab !py-1 !text-xs', 'is-active' => $days === $value])>{{ $label }}</a>
        @endforeach
    </div>
</x-admin.header>
@include('admin.seo._tabs')

<div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <x-admin.stat label="Searches on Panmotive" :value="$site['total']" icon="search" hint="Typed into the shop's search box" />
    <x-admin.stat label="Different searches" :value="$site['unique']" icon="list" />
    <x-admin.stat label="Found nothing" :value="$site['zeroShare'] * 100" suffix="%" :decimals="0" icon="alert" hint="Searches with zero results" />
    <x-admin.stat label="Opened a part" :value="$site['clickShare'] * 100" suffix="%" :decimals="0" icon="arrow-right" hint="Searches followed by opening a listing" />
</div>

@if ($site['total'] === 0)
    <x-admin.card class="mb-6"><x-admin.empty icon="clock" title="No shopper searches recorded yet" text="Panmotive started recording the words shoppers type into the search box. Check back in a few days. Only the words are kept, never who searched." /></x-admin.card>
@endif

<div class="grid gap-4 xl:grid-cols-2">
    <x-admin.card title="Searched but found nothing" subtitle="Shoppers wanted these and left empty-handed. Tell sellers about the demand, or ask a seller to use these words in a listing title." flush>
        @if (empty($zero))
            <x-admin.empty icon="check" title="Every search found something" />
        @else
            <div class="overflow-x-auto"><table class="adm-table">
                <thead><tr><th>Search</th><th class="text-right">Times</th><th>Page that should win it</th></tr></thead>
                <tbody>@foreach ($zero as $r)<tr><td class="font-medium">{{ $r['query'] }}</td><td class="text-right tabular-nums">{{ $r['searches'] }}</td><td>{!! $pageLink($r['page']) !!}</td></tr>@endforeach</tbody>
            </table></div>
        @endif
    </x-admin.card>

    <x-admin.card title="Top searches on Panmotive" subtitle="What shoppers want most" flush>
        @if (empty($top))
            <x-admin.empty icon="search" title="No searches yet" />
        @else
            <div class="overflow-x-auto"><table class="adm-table">
                <thead><tr><th>Search</th><th class="text-right">Times</th><th class="text-right">Results</th><th>Best page</th></tr></thead>
                <tbody>@foreach ($top as $r)<tr><td class="font-medium">{{ $r['query'] }}</td><td class="text-right tabular-nums">{{ $r['searches'] }}</td><td class="text-right tabular-nums text-muted">{{ $r['results'] }}</td><td>{!! $pageLink($r['page']) !!}</td></tr>@endforeach</tbody>
            </table></div>
        @endif
    </x-admin.card>
</div>

@if (! empty($noClick))
    <x-admin.card title="Found parts, but nobody opened one" subtitle="The results didn't look right to shoppers. Search these yourself: are the right parts at the top? Are the photos and titles clear?" flush class="mt-4">
        <div class="overflow-x-auto"><table class="adm-table">
            <thead><tr><th>Search</th><th class="text-right">Times</th><th class="text-right">Results</th><th></th></tr></thead>
            <tbody>@foreach ($noClick as $r)<tr><td class="font-medium">{{ $r['query'] }}</td><td class="text-right tabular-nums">{{ $r['searches'] }}</td><td class="text-right tabular-nums text-muted">{{ $r['results'] }}</td>
                <td class="text-right"><a href="{{ \App\Support\Seo\Seo::siteUrl() }}/shop?q={{ urlencode($r['query']) }}" target="_blank" rel="noopener" class="text-xs font-medium text-accent hover:underline">See the results</a></td></tr>@endforeach</tbody>
        </table></div>
    </x-admin.card>
@endif

<x-admin.card title="Searches on Google" subtitle="Last 28 days, from Search Console: the words that showed Panmotive in Google." flush class="mt-4">
    @if (! $connected)
        <x-admin.empty icon="search" title="Connect Google to see these" text="Follow the steps on the Dashboard tab. Then every Google search that shows Panmotive appears here with its position." />
    @elseif ($error)
        <p class="px-5 py-4 text-sm text-rose-600 dark:text-rose-400">{{ $error }}</p>
    @elseif (empty($google))
        <x-admin.empty icon="clock" title="No Google searches yet" text="New sites take a few days to a few weeks to start showing up." />
    @else
        <div class="overflow-x-auto"><table class="adm-table">
            <thead><tr><th>Search</th><th class="text-right">Seen</th><th class="text-right">Clicks</th><th class="text-right">Position</th><th>Best page</th><th></th></tr></thead>
            <tbody>
                @foreach ($google as $r)
                    <tr>
                        <td class="font-medium">{{ $r['key'] }}</td>
                        <td class="text-right tabular-nums text-muted">{{ number_format($r['impressions']) }}</td>
                        <td class="text-right tabular-nums">{{ number_format($r['clicks']) }}</td>
                        <td class="text-right tabular-nums">{{ $r['position'] }}</td>
                        <td>{!! $pageLink($r['page']) !!}</td>
                        <td class="text-right">
                            @if (isset($tracked[$r['key']]))<span class="text-xs text-muted">Tracked</span>
                            @else<form method="POST" action="{{ route('admin.seo.ranks.track') }}">@csrf<input type="hidden" name="keyword" value="{{ $r['key'] }}"><button class="text-xs font-semibold text-accent hover:underline">Track</button></form>@endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</x-admin.card>
@endsection
