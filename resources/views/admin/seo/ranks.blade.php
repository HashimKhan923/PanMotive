@extends('layouts.admin')

@section('title', 'SEO · Rank tracker')

@section('content')
<x-admin.header title="SEO · Rank tracker" subtitle="Watch where Panmotive ranks on Google for the searches that matter most to you. Updated every morning from Search Console. Position 1 is the top of Google; 1–10 is page 1.">
    <form method="POST" action="{{ route('admin.seo.ranks.track') }}" class="flex flex-wrap items-center gap-2">
        @csrf
        <input name="keyword" required minlength="2" maxlength="120" placeholder="e.g. honda civic tail lights" class="input h-9 w-64 text-sm" aria-label="Search to track">
        <button class="btn-accent btn-sm">Track</button>
    </form>
</x-admin.header>
@include('admin.seo._tabs')

@unless ($connected)
    <div class="mb-6 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-700 dark:text-amber-300">
        Google isn't connected yet, so positions can't be read. You can add searches now; their positions fill in once you connect Search Console on the Dashboard tab.
    </div>
@endunless

<x-admin.card :title="$rows->count().' of '.$limit.' searches tracked'" flush class="mb-6">
    @if ($rows->isEmpty())
        <x-admin.empty icon="chart" title="Nothing tracked yet" text="Add the searches your customers would type, like “2018 civic headlights” or “camry body kit”. Start with 10–20." />
    @else
        <div class="overflow-x-auto"><table class="adm-table">
            <thead><tr><th>Search</th><th class="text-right">Position</th><th class="text-right">Week change</th><th class="text-right">Best</th><th class="text-right">Clicks (28 days)</th><th>Last 30 days</th><th></th></tr></thead>
            <tbody>
                @foreach ($rows as $r)
                    @php
                        $vals = array_values(array_filter($r['line'], fn ($v) => $v !== null));
                        $lo = $vals ? min($vals) : 0;
                        $hi = $vals ? max($vals) : 1;
                        $n = max(1, count($r['line']) - 1);
                        $segments = [];
                        $seg = [];
                        foreach ($r['line'] as $i => $v) {
                            if ($v === null) { if ($seg) { $segments[] = $seg; } $seg = []; continue; }
                            $y = $hi > $lo ? 2 + ($v - $lo) / ($hi - $lo) * 20 : 12;   // lower position = higher line
                            $seg[] = round($i / $n * 100, 1).','.round($y, 1);
                        }
                        if ($seg) { $segments[] = $seg; }
                    @endphp
                    <tr>
                        <td class="font-medium">
                            {{ $r['keyword'] }}
                            @if ($r['event'] === 'entered')<x-admin.status value="on" label="Reached page 1" class="ml-1" />@endif
                            @if ($r['event'] === 'dropped')<x-admin.status value="failed" label="Left page 1" class="ml-1" />@endif
                        </td>
                        <td class="text-right tabular-nums font-semibold">
                            @if ($r['position'] !== null){{ number_format($r['position'], 1) }}
                            @elseif ($r['tracking'])<span class="text-xs font-normal text-muted" title="Google didn't show Panmotive for this search recently">Not shown</span>
                            @else<span class="text-xs font-normal text-muted">Waiting</span>@endif
                        </td>
                        <td class="text-right tabular-nums">
                            @if ($r['change'] !== null && abs($r['change']) >= 0.1)
                                <span @class(['font-semibold', 'text-emerald-600 dark:text-emerald-400' => $r['change'] > 0, 'text-rose-600 dark:text-rose-400' => $r['change'] < 0])>{{ $r['change'] > 0 ? '▲' : '▼' }} {{ number_format(abs($r['change']), 1) }}</span>
                            @else<span class="text-muted">—</span>@endif
                        </td>
                        <td class="text-right tabular-nums text-muted">{{ $r['best'] !== null ? number_format($r['best'], 1) : '—' }}</td>
                        <td class="text-right tabular-nums">{{ number_format($r['clicks']) }}</td>
                        <td>
                            @if ($vals)
                                <svg viewBox="0 0 100 24" preserveAspectRatio="none" class="h-6 w-28 text-chart" role="img" aria-label="Position over the last 30 days: from {{ number_format($r['line'][array_key_first(array_filter($r['line'], fn ($v) => $v !== null))], 1) }} to {{ number_format(end($vals), 1) }}">
                                    @foreach ($segments as $s)
                                        @if (count($s) === 1)<circle cx="{{ explode(',', $s[0])[0] }}" cy="{{ explode(',', $s[0])[1] }}" r="1.5" fill="currentColor" />
                                        @else<polyline points="{{ implode(' ', $s) }}" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke-linecap="round" />@endif
                                    @endforeach
                                </svg>
                            @else<span class="text-xs text-muted">—</span>@endif
                        </td>
                        <td class="text-right">
                            <x-admin.action :url="route('admin.seo.ranks.untrack', $r['id'])" method="DELETE" label="Remove" size="xs" :title="'Stop tracking “'.$r['keyword'].'”?'" body="Its saved history is deleted too." />
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</x-admin.card>

@if ($suggest)
    <x-admin.card title="Suggestions from your Google searches" subtitle="Searches Google already shows Panmotive for. Close to page 1 first.">
        <div class="flex flex-wrap gap-2">
            @foreach ($suggest as $s)
                <form method="POST" action="{{ route('admin.seo.ranks.track') }}">
                    @csrf
                    <input type="hidden" name="keyword" value="{{ $s['key'] }}">
                    <button class="rounded-lg border border-line px-2.5 py-1 text-xs font-medium transition hover:border-accent/50 hover:text-accent" title="Position {{ $s['position'] }}, seen {{ number_format($s['impressions']) }} times">
                        + {{ $s['key'] }} <span class="tabular-nums opacity-70">#{{ $s['position'] }}</span>
                    </button>
                </form>
            @endforeach
        </div>
    </x-admin.card>
@endif

<x-admin.card title="How to read this" class="mt-6">
    <ul class="list-disc space-y-1.5 pl-5 text-sm text-muted">
        <li><strong class="text-fg">Position</strong> is the average spot Panmotive had in Google for that search. Smaller is better: 1–10 is page 1, 11–20 is page 2.</li>
        <li><strong class="text-fg">Not shown</strong> means Google didn't show Panmotive for that search recently. Make sure a page uses those exact words (Pages tab).</li>
        <li>Rankings move a little every day. Look at the trend over weeks, not one day.</li>
    </ul>
</x-admin.card>
@endsection
