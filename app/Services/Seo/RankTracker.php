<?php

namespace App\Services\Seo;

use App\Models\SeoKeywordRank;
use App\Models\SeoTrackedKeyword;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Rank Tracker: where Panmotive ranks on Google for the searches the owner watches, one reading per
 * day from Search Console (free; no outside rank-checking service). A search Google didn't show
 * Panmotive for that day is stored as "not seen".
 */
class RankTracker
{
    /** Google's numbers are final about three days later. */
    private const FINAL_AFTER_DAYS = 3;

    public function __construct(private SearchConsole $gsc) {}

    /** Daily: fill in any missing days (up to a month back) for every watched search. */
    public function sync(): int
    {
        if (! $this->gsc->connected()) {
            return 0;
        }
        $saved = 0;
        $latest = now()->subDays(self::FINAL_AFTER_DAYS)->startOfDay();

        foreach (SeoTrackedKeyword::all() as $kw) {
            $have = $kw->ranks()->max('date');
            $from = $have ? Carbon::parse($have)->addDay() : $latest->copy()->subDays(29);
            if ($from->gt($latest)) {
                continue;
            }
            $saved += $this->fill($kw, $from, $latest);
        }

        return $saved;
    }

    /** One Search Console call per search: its position on each day in the range. */
    public function fill(SeoTrackedKeyword $kw, Carbon $from, Carbon $to): int
    {
        $rows = collect($this->gsc->query($from, $to, ['date'], 500, $kw->keyword))->keyBy(fn ($r) => $r['keys'][0]);

        $n = 0;
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $r = $rows[$d->toDateString()] ?? null;
            SeoKeywordRank::updateOrCreate(
                ['seo_tracked_keyword_id' => $kw->id, 'date' => $d->toDateString()],
                ['position' => $r ? round((float) $r['position'], 1) : null, 'clicks' => (int) ($r['clicks'] ?? 0), 'impressions' => (int) ($r['impressions'] ?? 0)],
            );
            $n++;
        }

        return $n;
    }

    /**
     * Every watched search with its latest position, the change over a week, the best position,
     * clicks and a 30-day line, plus a flag when it just reached or left page 1.
     */
    public function overview(): Collection
    {
        $since = now()->subDays(90)->toDateString();

        return SeoTrackedKeyword::with(['ranks' => fn ($q) => $q->where('date', '>=', $since)->orderBy('date')])
            ->orderBy('keyword')->get()
            ->map(function (SeoTrackedKeyword $kw) {
                $seen = $kw->ranks->whereNotNull('position');
                $last = $seen->last();
                $weekAgo = $last ? $seen->filter(fn ($r) => $r->date->lte($last->date->copy()->subDays(7)))->last() : null;
                $now = $last?->position;
                $before = $weekAgo?->position;

                return [
                    'id' => $kw->id,
                    'keyword' => $kw->keyword,
                    'position' => $now,
                    'date' => $last?->date,
                    'change' => $now !== null && $before !== null ? round($before - $now, 1) : null,   // + = moved up
                    'best' => $seen->min('position'),
                    'clicks' => (int) $kw->ranks->where('date', '>=', now()->subDays(28))->sum('clicks'),
                    'line' => $kw->ranks->slice(-30)->map(fn ($r) => $r->position)->values()->all(),
                    'event' => match (true) {
                        $now !== null && $now <= 10 && ($before === null || $before > 10) => 'entered',
                        $before !== null && $before <= 10 && ($now === null || $now > 10) => 'dropped',
                        default => null,
                    },
                    'tracking' => $kw->ranks->isNotEmpty(),
                ];
            });
    }
}
