{{-- Site Health summary for the SEO dashboard. --}}
<x-admin.card title="Site health">
    @if ($health)
        @php($g = $health->grade())
        <div class="flex items-end justify-between gap-3">
            <p class="text-3xl font-bold tabular-nums">{{ $health->score }}<span class="text-base font-medium text-muted">/100</span></p>
            <x-admin.status :value="['good' => 'on', 'watch' => 'warning', 'poor' => 'failed', 'none' => 'none'][$g['tone']]" :label="$g['label']" />
        </div>
        @php($bySeverity = collect($health->issues)->countBy('severity'))
        <p class="mt-2 text-xs text-muted">
            {{ (int) ($bySeverity['critical'] ?? 0) }} to fix now · {{ (int) ($bySeverity['warning'] ?? 0) }} should fix · checked {{ $health->finished_at?->diffForHumans() }}
        </p>
    @else
        <p class="text-sm text-muted">No check-up has run yet.</p>
    @endif
    <a href="{{ route('admin.seo.health') }}" class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-accent hover:underline">Open Site health <x-ui.icon name="arrow-right" class="w-3.5 h-3.5" /></a>
</x-admin.card>
