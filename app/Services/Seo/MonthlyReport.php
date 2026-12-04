<?php

namespace App\Services\Seo;

use App\Models\Guide;
use App\Models\Product;
use App\Models\SearchLog;
use App\Models\SeoHealthRun;
use App\Models\SeoPage;
use App\Models\SeoReport;
use App\Models\SeoTask;
use App\Support\Seo\ListingSeo;
use Illuminate\Support\Carbon;

/**
 * The Monthly SEO Report: one page on how the month went on Google and on Panmotive, saved so the
 * owner can compare months, with three recommendations for next month. Built on the 3rd (Google's
 * numbers are final by then) and optionally emailed.
 */
class MonthlyReport
{
    public function __construct(private SearchConsole $gsc, private LandingPages $pages, private KeywordInsights $keywords) {}

    public function build(Carbon $month): SeoReport
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();

        $data = [
            'month' => $from->format('F Y'),
            'google' => $this->google($from, $to),
            'site' => $this->site($from, $to),
        ];
        $data['recommendations'] = $this->recommend($data);

        return SeoReport::updateOrCreate(['month' => $from->format('Y-m')], ['data' => $data]);
    }

    private function google(Carbon $from, Carbon $to): ?array
    {
        if (! $this->gsc->connected()) {
            return null;
        }
        $end = $to->copy()->min(now()->subDays(SearchConsole::LAG_DAYS)->startOfDay());
        if ($end->lt($from)) {
            return null;
        }
        $prevFrom = $from->copy()->subMonthNoOverflow()->startOfMonth();
        $prevTo = $prevFrom->copy()->endOfMonth();

        try {
            $sum = function (array $rows) {
                $c = (int) array_sum(array_column($rows, 'clicks'));
                $i = (int) array_sum(array_column($rows, 'impressions'));
                $p = $i ? round(array_sum(array_map(fn ($r) => $r['position'] * $r['impressions'], $rows)) / $i, 1) : null;

                return ['clicks' => $c, 'impressions' => $i, 'ctr' => $i ? $c / $i : 0, 'position' => $p];
            };
            $now = $sum($this->gsc->query($from, $end, ['date']));
            $before = $sum($this->gsc->query($prevFrom, $prevTo, ['date']));

            $key = fn (array $rows) => collect($rows)->keyBy(fn ($r) => $r['keys'][0]);
            $q = $key($this->gsc->query($from, $end, ['query']));
            $qPrev = $key($this->gsc->query($prevFrom, $prevTo, ['query']));
            $p = $key($this->gsc->query($from, $end, ['page']));
            $pPrev = $key($this->gsc->query($prevFrom, $prevTo, ['page']));
        } catch (\Throwable $e) {
            return ['error' => $e->getMessage()];
        }

        $improving = $q->filter(fn ($r, $k) => isset($qPrev[$k]) && $r['impressions'] >= 5 && $qPrev[$k]['position'] - $r['position'] >= 2)
            ->map(fn ($r, $k) => ['key' => $k, 'from' => round($qPrev[$k]['position'], 1), 'to' => round($r['position'], 1)])
            ->sortByDesc(fn ($r) => $r['from'] - $r['to'])->take(5)->values()->all();
        $newPage1 = $q->filter(fn ($r, $k) => $r['position'] <= 10 && $r['impressions'] >= 5 && (! isset($qPrev[$k]) || $qPrev[$k]['position'] > 10))
            ->map(fn ($r, $k) => ['key' => $k, 'position' => round($r['position'], 1)])->sortBy('position')->take(5)->values()->all();
        $topPages = $p->sortByDesc('clicks')->take(5)->map(fn ($r, $k) => ['key' => $k, 'clicks' => (int) $r['clicks'], 'before' => (int) ($pPrev[$k]['clicks'] ?? 0)])->values()->all();
        $newPages = $p->filter(fn ($r, $k) => $r['clicks'] >= 1 && empty($pPrev[$k]['clicks']))
            ->sortByDesc('clicks')->take(5)->map(fn ($r, $k) => ['key' => $k, 'clicks' => (int) $r['clicks']])->values()->all();
        $almost = $q->filter(fn ($r) => $r['position'] >= 8 && $r['position'] <= 20 && $r['impressions'] >= 10)
            ->sortByDesc('impressions')->take(3)->map(fn ($r, $k) => ['key' => $k, 'position' => round($r['position'], 1)])->values()->all();

        return compact('now', 'before', 'improving', 'newPage1', 'topPages', 'newPages', 'almost') + ['partial' => $end->lt($to)];
    }

    private function site(Carbon $from, Carbon $to): array
    {
        $health = SeoHealthRun::where('status', 'done')->where('created_at', '<=', $to)->latest('id')->first();
        $healthBefore = SeoHealthRun::where('status', 'done')->where('created_at', '<', $from)->latest('id')->first();
        $tasks = SeoTask::whereBetween('week', [$from->copy()->startOfWeek()->toDateString(), $to->toDateString()]);
        $live = Product::listed()->original()->count();
        $hidden = count(ListingSeo::hidden());
        $searches = SearchLog::whereBetween('created_at', [$from, $to]);
        $total = (clone $searches)->count();

        return [
            'health' => $health?->score,
            'healthBefore' => $healthBefore?->score,
            'jobsDone' => (clone $tasks)->whereNotNull('done_at')->count(),
            'jobsTotal' => (clone $tasks)->count(),
            'guides' => Guide::published()->whereBetween('published_at', [$from, $to])->pluck('title')->all(),
            'pages' => $this->pages->all()->count(),
            'pagesOnGoogle' => $this->pages->indexable()->count(),
            'ownWords' => SeoPage::count(),
            'listingsLive' => $live,
            'listingsOnGoogle' => max(0, $live - $hidden),
            'searches' => $total,
            'zeroShare' => $total ? (clone $searches)->where('results', 0)->count() / $total : 0,
            'topZero' => collect($this->keywords->siteSearches((int) max(1, $from->diffInDays(now()) + 1))['zero'])->take(3)->pluck('query')->all(),
        ];
    }

    /** Three things to focus on next month, most important first. */
    private function recommend(array $d): array
    {
        $g = $d['google'];
        $s = $d['site'];
        $out = [];
        if ($g === null) {
            $out[] = 'Connect Google Search Console (SEO → Dashboard) so next month’s report shows your Google clicks and rankings.';
        }
        if ($s['health'] !== null && $s['health'] < 85) {
            $out[] = 'Raise your Site Health score from '.$s['health'].' to 85+: fix the “Fix now” and “Should fix” items first.';
        }
        foreach (array_slice($g['almost'] ?? [], 0, 2) as $a) {
            $out[] = 'Push “'.$a['key'].'” (position '.$a['position'].') onto page 1: improve the page that should win it and link to it from a guide.';
        }
        if ($s['listingsLive'] && ($s['listingsLive'] - $s['listingsOnGoogle']) / $s['listingsLive'] > 0.05) {
            $out[] = 'Get '.($s['listingsLive'] - $s['listingsOnGoogle']).' listings onto Google: remind the stores on the Listings tab.';
        }
        if (count($s['guides']) < 2) {
            $out[] = 'Publish at least 2 guides next month. Start from the ideas on the Guides tab.';
        }
        if ($s['topZero']) {
            $out[] = 'Shoppers searched for “'.$s['topZero'][0].'” and found nothing. Tell your sellers there is demand.';
        }
        if ($s['ownWords'] < 20) {
            $out[] = 'Put your own words on '.(20 - $s['ownWords']).' more of your biggest pages (SEO → Pages).';
        }

        return array_slice($out, 0, 3);
    }
}
