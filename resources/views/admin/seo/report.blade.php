@extends('layouts.admin')

@section('title', 'SEO report · '.$d['month'])

@section('content')
@php
    $g = $d['google'];
    $s = $d['site'];
    $pct = fn ($now, $before) => $before > 0 ? round(($now - $before) / $before * 100, 1) : null;
    $path = fn (string $url) => \Illuminate\Support\Str::limit(preg_replace('#^https?://[^/]+#', '', $url) ?: '/', 70);
@endphp
<x-admin.header :title="'SEO report · '.$d['month']" :subtitle="'Made '.$report->updated_at->format('M j, Y').($report->emailed_at ? ' · emailed '.$report->emailed_at->format('M j') : '')" :back="route('admin.seo.reports')" />
@include('admin.seo._tabs')

<x-admin.card title="Focus on next month" class="mb-6">
    <ol class="list-decimal space-y-2 pl-5 text-sm">
        @foreach ($d['recommendations'] as $r)<li>{{ $r }}</li>@endforeach
    </ol>
</x-admin.card>

<h2 class="mb-3 text-sm font-semibold">Google</h2>
@if ($g === null)
    <x-admin.card class="mb-6"><p class="text-sm text-muted">Google Search Console wasn't connected this month, so there are no Google numbers. Connect it on the Dashboard tab.</p></x-admin.card>
@elseif (isset($g['error']))
    <x-admin.card class="mb-6"><p class="text-sm text-rose-600 dark:text-rose-400">Couldn't read Google's numbers: {{ $g['error'] }}</p></x-admin.card>
@else
    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-admin.stat label="Clicks from Google" :value="$g['now']['clicks']" :delta="$pct($g['now']['clicks'], $g['before']['clicks'])" />
        <x-admin.stat label="Times seen" :value="$g['now']['impressions']" :delta="$pct($g['now']['impressions'], $g['before']['impressions'])" />
        <x-admin.stat label="Click rate" :value="$g['now']['ctr'] * 100" suffix="%" :decimals="1" :hint="'Was '.number_format($g['before']['ctr'] * 100, 1).'%'" />
        <x-admin.stat label="Average position" :value="$g['now']['position'] ?? '—'" :decimals="1" :hint="$g['before']['position'] ? 'Was '.$g['before']['position'].' (lower is better)' : 'Lower is better'" />
    </div>
    @if ($g['partial'])<p class="mb-4 text-xs text-muted">This month isn't over yet, so the Google numbers cover it only up to a few days ago.</p>@endif

    <div class="mb-6 grid gap-4 xl:grid-cols-2">
        <x-admin.card title="Searches that moved up" flush>
            @if (empty($g['improving']))<x-admin.empty icon="chart" title="No big moves this month" />
            @else<table class="adm-table"><thead><tr><th>Search</th><th class="text-right">Position</th></tr></thead><tbody>
                @foreach ($g['improving'] as $r)<tr><td class="font-medium">{{ $r['key'] }}</td><td class="whitespace-nowrap text-right tabular-nums">{{ $r['from'] }} → <strong class="text-emerald-600 dark:text-emerald-400">{{ $r['to'] }}</strong></td></tr>@endforeach
            </tbody></table>@endif
        </x-admin.card>
        <x-admin.card title="New on page 1" flush>
            @if (empty($g['newPage1']))<x-admin.empty icon="search" title="None yet" text="Keep going: page 1 usually comes after a few months." />
            @else<table class="adm-table"><thead><tr><th>Search</th><th class="text-right">Position</th></tr></thead><tbody>
                @foreach ($g['newPage1'] as $r)<tr><td class="font-medium">{{ $r['key'] }}</td><td class="text-right tabular-nums">{{ $r['position'] }}</td></tr>@endforeach
            </tbody></table>@endif
        </x-admin.card>
        <x-admin.card title="Top pages" flush>
            @if (empty($g['topPages']))<x-admin.empty icon="list" title="No clicks yet" />
            @else<table class="adm-table"><thead><tr><th>Page</th><th class="text-right">Clicks</th><th class="text-right">Month before</th></tr></thead><tbody>
                @foreach ($g['topPages'] as $r)<tr><td class="max-w-xs truncate"><a href="{{ $r['key'] }}" target="_blank" rel="noopener" class="hover:text-accent">{{ $path($r['key']) }}</a></td><td class="text-right tabular-nums">{{ $r['clicks'] }}</td><td class="text-right tabular-nums text-muted">{{ $r['before'] }}</td></tr>@endforeach
            </tbody></table>@endif
        </x-admin.card>
        <x-admin.card title="Pages that got their first visitors" flush>
            @if (empty($g['newPages']))<x-admin.empty icon="list" title="None this month" />
            @else<table class="adm-table"><thead><tr><th>Page</th><th class="text-right">Clicks</th></tr></thead><tbody>
                @foreach ($g['newPages'] as $r)<tr><td class="max-w-xs truncate"><a href="{{ $r['key'] }}" target="_blank" rel="noopener" class="hover:text-accent">{{ $path($r['key']) }}</a></td><td class="text-right tabular-nums">{{ $r['clicks'] }}</td></tr>@endforeach
            </tbody></table>@endif
        </x-admin.card>
    </div>
@endif

<h2 class="mb-3 text-sm font-semibold">On Panmotive</h2>
<div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <x-admin.stat label="Site Health" :value="$s['health'] !== null ? $s['health'].'/100' : '—'" :hint="$s['healthBefore'] !== null ? 'Was '.$s['healthBefore'].' at the start of the month' : 'No earlier check'" />
    <x-admin.stat label="To-Do jobs done" :value="$s['jobsDone'].' of '.$s['jobsTotal']" />
    <x-admin.stat label="Guides published" :value="count($s['guides'])" :hint="$s['guides'] ? \Illuminate\Support\Str::limit(implode(', ', $s['guides']), 60) : 'None this month'" />
    <x-admin.stat label="Listings on Google" :value="number_format($s['listingsOnGoogle']).' of '.number_format($s['listingsLive'])" />
    <x-admin.stat label="Pages offered to Google" :value="number_format($s['pagesOnGoogle'])" :hint="number_format($s['pages']).' pages in total'" />
    <x-admin.stat label="Pages with your words" :value="$s['ownWords']" />
    <x-admin.stat label="Shop searches" :value="$s['searches']" :hint="round($s['zeroShare'] * 100).'% found nothing'" />
    <x-admin.stat label="Top “found nothing”" :value="$s['topZero'][0] ?? '—'" :hint="count($s['topZero']) > 1 ? 'Also: '.implode(', ', array_slice($s['topZero'], 1)) : null" />
</div>
@endsection
