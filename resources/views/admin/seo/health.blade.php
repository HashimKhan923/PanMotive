@extends('layouts.admin')

@section('title', 'SEO · Site health')

@section('content')
<x-admin.header title="SEO · Site health" subtitle="A check-up of the shop the way Google sees it: pages that fail, broken links, missing titles, slow pages and more. It runs by itself every Monday morning and only reads pages; it never changes anything.">
    <form method="POST" action="{{ route('admin.seo.health.run') }}">
        @csrf
        <button class="btn-accent btn-sm" @disabled($pending)><x-ui.icon name="refresh" class="w-4 h-4" /> {{ $pending ? 'Checking…' : 'Run check now' }}</button>
    </form>
</x-admin.header>
@include('admin.seo._tabs')

@if ($pending)
    <div class="mb-6 flex items-center gap-3 rounded-xl border border-line bg-surface-2 px-4 py-3 text-sm" x-data x-init="setTimeout(() => location.reload(), 20000)">
        <span class="h-2 w-2 animate-pulse rounded-full bg-accent"></span>
        <span>{{ $pending->status === 'queued' ? 'The check starts within a minute' : 'Checking the shop' }}, started {{ $pending->created_at->diffForHumans() }}. It takes a few minutes; this page refreshes by itself.</span>
    </div>
@endif

@if ($failed)
    <div class="mb-6 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-600 dark:text-rose-300">
        The last check stopped with an error ({{ $failed->finished_at?->diffForHumans() }}): {{ $failed->error }}. Try again; if it keeps failing, tell your developer.
    </div>
@endif

@if (! $latest)
    <x-admin.card>
        <x-admin.empty icon="search" title="No check-up yet" text="Click &quot;Run check now&quot;. The first check takes a few minutes." />
    </x-admin.card>
@else
    @php
        $g = $latest->grade();
        $issues = collect($latest->issues);
        $bySeverity = $issues->groupBy('severity');
    @endphp
    {{-- The last check ran while the shop was closed, so it only read the "back soon" page. --}}
    @if ($issues->contains('key', 'maintenance') && ! config('marketplace.platform.maintenance'))
        <div class="mb-4 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-700 dark:text-amber-400">
            This check ran while Maintenance mode was on, so it couldn't read the shop. Maintenance is off now: click <strong>Run check now</strong> for real results.
        </div>
    @endif

    <div class="mb-6 grid gap-4 lg:grid-cols-4">
        <div class="adm-card p-5 lg:col-span-1">
            <p class="text-xs font-medium text-muted">Health score</p>
            <p class="mt-1 text-4xl font-bold tabular-nums">{{ $latest->score }}<span class="text-lg font-medium text-muted">/100</span></p>
            <x-admin.status class="mt-2" :value="['good' => 'on', 'watch' => 'warning', 'poor' => 'failed', 'none' => 'none'][$g['tone']]" :label="$g['label']" />
            <p class="mt-3 text-xs text-muted">{{ number_format($latest->pages_checked) }} pages read, {{ number_format($latest->links_checked) }} more links tested · {{ $latest->finished_at?->diffForHumans() }}</p>
        </div>
        <x-admin.stat label="Fix now" :value="$bySeverity->get('critical', collect())->count()" icon="alert" hint="Problems that stop pages showing on Google" />
        <x-admin.stat label="Should fix" :value="$bySeverity->get('warning', collect())->count()" icon="list" hint="Hurt rankings or clicks" />
        <x-admin.stat label="Good to know" :value="$bySeverity->get('notice', collect())->count()" icon="check" hint="Small improvements" />
    </div>

    @if ($history->count() > 1)
        <x-admin.card title="Score over time" subtitle="Last {{ $history->count() }} check-ups" class="mb-6">
            <x-admin.bars :rows="$history->map(fn ($r) => ['label' => $r->finished_at?->format('M j, g:ia'), 'value' => $r->score])->all()" />
        </x-admin.card>
    @endif

    @if ($issues->isEmpty())
        <x-admin.card><x-admin.empty icon="check" title="Everything looks healthy" text="No problems found. The next check runs on Monday." /></x-admin.card>
    @else
        @foreach (\App\Services\Seo\SiteHealth::SEVERITY as $severity => $heading)
            @continue(! $bySeverity->has($severity))
            <h2 class="mb-3 mt-8 flex items-center gap-2 text-sm font-semibold first:mt-0">
                <x-admin.status :value="['critical' => 'critical', 'warning' => 'warning', 'notice' => 'info'][$severity]" :label="$heading" />
            </h2>
            <div class="space-y-3">
                @foreach ($bySeverity[$severity] as $issue)
                    <details class="adm-card group" @if ($severity === 'critical') open @endif>
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-4">
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold">{{ $issue['title'] }}</span>
                                <span class="mt-0.5 block text-xs text-muted">{{ $issue['why'] }}</span>
                            </span>
                            <span class="flex shrink-0 items-center gap-2">
                                <span class="rounded-full bg-surface-2 px-2 py-0.5 text-xs font-semibold tabular-nums">{{ number_format($issue['count']) }}</span>
                                <x-ui.icon name="chevron-down" class="w-4 h-4 text-muted transition group-open:rotate-180" />
                            </span>
                        </summary>
                        <div class="border-t border-line/60 px-5 py-4">
                            <p class="text-sm"><strong>How to fix:</strong> {{ $issue['fix'] }}</p>
                            @if ($issue['route'] && \Illuminate\Support\Facades\Route::has($issue['route']))
                                <a href="{{ route($issue['route']) }}" class="btn-ghost btn-sm mt-3">Open the fix</a>
                            @endif
                            @if (! $issue['route'])
                                <div class="mt-3 overflow-x-auto"><table class="adm-table">
                                    <thead><tr><th>Page</th><th>Details</th></tr></thead>
                                    <tbody>
                                        @foreach ($issue['items'] as $item)
                                            <tr>
                                                <td class="max-w-sm truncate"><a href="{{ $item['url'] }}" target="_blank" rel="noopener" class="hover:text-accent" title="{{ $item['url'] }}">{{ preg_replace('#^https?://[^/]+#', '', $item['url']) ?: '/' }}</a></td>
                                                <td class="text-muted">{{ $item['detail'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table></div>
                                @if ($issue['count'] > count($issue['items']))<p class="mt-2 text-xs text-muted">Showing the first {{ count($issue['items']) }} of {{ number_format($issue['count']) }}.</p>@endif
                            @else
                                <p class="mt-2 text-xs text-muted">{{ $issue['items'][0]['detail'] ?? '' }}</p>
                            @endif
                        </div>
                    </details>
                @endforeach
            </div>
        @endforeach
    @endif
@endif
@endsection
