<?php

namespace App\Services\Seo;

use App\Models\SearchLog;
use App\Models\SellerProfile;
use App\Models\SeoHealthRun;
use App\Models\SeoPage;
use App\Models\SeoTask;
use App\Support\Seo\ListingSeo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The owner's Weekly SEO To-Do: the five most useful jobs this week, picked from Site Health,
 * Google's numbers, the Rank Tracker, site searches that found nothing, listings waiting for their
 * sellers and pages still on automatic text. Picked once per week (Monday) so the list stays put.
 */
class WeeklyTodo
{
    public const SIZE = 5;

    public function __construct(
        private SearchConsole $gsc,
        private KeywordInsights $keywords,
        private RankTracker $ranks,
        private LandingPages $pages,
    ) {}

    public static function week(): string
    {
        return now()->startOfWeek()->toDateString();
    }

    /** This week's jobs, picking them first if this is the first look this week. */
    public function current(): Collection
    {
        $week = self::week();
        if (! SeoTask::where('week', $week)->exists()) {
            Cache::lock('seo.todo.'.$week, 30)->block(10, function () use ($week) {
                if (! SeoTask::where('week', $week)->exists()) {
                    $this->pick($week);
                }
            });
        }

        // "The shop is closed for maintenance" is done the moment maintenance is switched off.
        if (! config('marketplace.platform.maintenance')) {
            SeoTask::where('week', $week)->where('key', 'health:maintenance')->whereNull('done_at')->update(['done_at' => now()]);
        }

        return SeoTask::where('week', $week)->orderByRaw('done_at IS NOT NULL')->orderByDesc('priority')->get();
    }

    /** Swap the unfinished jobs for fresh ones (finished jobs stay). */
    public function refresh(): void
    {
        $week = self::week();
        SeoTask::where('week', $week)->whereNull('done_at')->delete();
        $this->pick($week, SeoTask::where('week', $week)->pluck('key')->all());
    }

    private function pick(string $week, array $skip = []): void
    {
        $have = count($skip);
        $perKind = [];
        foreach ($this->candidates()->sortByDesc('priority') as $task) {
            if ($have >= self::SIZE) {
                break;
            }
            if (in_array($task['key'], $skip, true) || ($perKind[$task['kind']] ?? 0) >= 2) {
                continue;
            }
            SeoTask::firstOrCreate(['week' => $week, 'key' => $task['key']], $task);
            $perKind[$task['kind']] = ($perKind[$task['kind']] ?? 0) + 1;
            $have++;
        }
    }

    /** Every possible job right now, each with a priority (higher = more useful). */
    public function candidates(): Collection
    {
        $out = collect();
        $add = function (string $kind, string $key, int $priority, string $title, string $body, string $url, string $action) use ($out) {
            $out->push(['kind' => $kind, 'key' => Str::limit($kind.':'.$key, 190, ''), 'priority' => min(65000, max(0, $priority)),
                'title' => Str::limit($title, 250), 'body' => $body, 'url' => $url, 'action' => $action]);
        };

        // 1. Google setup.
        $verified = filled(config('seo.google_verification')) || (bool) config('seo.wizard.gsc_verified');
        if (! $verified) {
            $add('setup', 'verify', 950, 'Verify Panmotive in Google Search Console', 'Until Google knows the site is yours it finds new pages slowly and you can\'t see your numbers. Step 2 on the Setup tab walks you through it (about 5 minutes).', route('admin.seo.index'), 'Open Setup');
        } elseif (! $this->gsc->connected()) {
            $add('setup', 'connect', 900, 'Connect your Google numbers', 'Connect Search Console on the Dashboard tab so this list can include the searches where you are close to page 1.', route('admin.seo.dashboard'), 'Open Dashboard');
        }

        // 2. Site Health problems that stop pages showing.
        $health = SeoHealthRun::where('status', 'done')->latest('id')->first();
        foreach (collect($health?->issues)->where('severity', 'critical') as $issue) {
            $add('health', $issue['key'], 850 + min(50, $issue['count']), 'Fix: '.mb_strtolower($issue['title']).' ('.$issue['count'].')', $issue['fix'], route('admin.seo.health'), 'Open Site health');
        }

        // 3. Google: close to page 1, seen but not clicked, losing visitors.
        $report = null;
        if ($this->gsc->connected()) {
            try {
                $report = $this->gsc->report(28);
            } catch (\Throwable) {
                $report = null;
            }
        }
        foreach (array_slice($report['almost'] ?? [], 0, 4) as $q) {
            $page = $this->keywords->bestPage($q['key']);
            $add('almost', $q['key'], 600 + min(300, $q['impressions']), '“'.$q['key'].'” is at position '.$q['position'].' on Google: push it onto page 1',
                'Google showed Panmotive '.number_format($q['impressions']).' times for this search last month, just below page 1. '
                .($page ? 'Improve the page that should win it: make sure its title, description and intro say these words.' : 'Find the page that should win it and make sure its title, description and intro say these words.'),
                $page ? route('admin.seo.pages.edit', ['path' => $page['path']]) : route('admin.seo.keywords'), $page ? 'Edit the page' : 'Open Keywords');
        }
        foreach (array_slice($report['lowClicks'] ?? [], 0, 2) as $q) {
            $page = $this->keywords->bestPage($q['key']);
            $add('clicks', $q['key'], 500 + min(200, intdiv($q['impressions'], 5)), 'People see you for “'.$q['key'].'” but rarely click',
                'You are on page 1, yet only '.number_format($q['ctr'] * 100, 1).'% click. A clearer Google title and description that mention price, stock or fitment usually fixes it.',
                $page ? route('admin.seo.pages.edit', ['path' => $page['path']]) : route('admin.seo.keywords'), $page ? 'Rewrite the title' : 'Open Keywords');
        }
        foreach (array_slice($report['losing'] ?? [], 0, 2) as $p) {
            $add('losing', $p['key'], 550 + min(200, ($p['prevClicks'] - $p['clicks']) * 10), 'A page is losing visitors: '.Str::limit(preg_replace('#^https?://[^/]+#', '', $p['key']), 70),
                'Clicks from Google fell from '.$p['prevClicks'].' to '.$p['clicks'].'. Open the page and check it still has parts in stock and looks right.', $p['key'], 'Open the page');
        }

        // 4. Rank Tracker: dropped off page 1.
        foreach ($this->gsc->connected() ? $this->ranks->overview()->where('event', 'dropped') : [] as $r) {
            $add('rank', $r['keyword'], 700, '“'.$r['keyword'].'” dropped off page 1', 'It is now at '.($r['position'] ?? 'not shown').'. Check that its page still has parts and that the title and intro mention these words.', route('admin.seo.ranks'), 'Open Rank tracker');
        }

        // 5. Shoppers searched Panmotive and found nothing.
        foreach (array_slice($this->keywords->siteSearches(28)['zero'], 0, 3) as $z) {
            if ($z['searches'] >= 3) {
                $add('zero', $z['query'], 400 + $z['searches'] * 10, $z['searches'].' shoppers searched “'.$z['query'].'” and found nothing',
                    'Either nobody sells it yet (tell your sellers there is demand) or a listing uses different words (ask the seller to add these words to the title).', route('admin.seo.keywords'), 'Open Keywords');
            }
        }

        // 6. Listings waiting for their seller.
        $hidden = collect(ListingSeo::hidden())->countBy(fn ($h) => $h['seller_id'])->sortDesc();
        foreach ($hidden->take(3) as $sellerId => $n) {
            $profile = SellerProfile::where('user_id', $sellerId)->first();
            if ($profile && $n >= 3 && ! Cache::has('seo.reminded.'.$sellerId)) {
                $add('listings', (string) $profile->id, 350 + $n * 5, 'Remind '.$profile->business_name.': '.$n.' listings are kept off Google',
                    'They are missing a photo, a real description, a category or fitment. One click sends the store a friendly reminder with a link to fix them.', route('admin.seo.listings'), 'Open Listings');
            }
        }

        // 7. Filler that always helps: put your own words on the biggest pages.
        $own = SeoPage::pluck('path')->flip();
        foreach ($this->pages->indexable()->sortByDesc('count')->reject(fn ($p) => isset($own[$p['path']]))->take(5) as $p) {
            $add('write', $p['path'], 150 + min(150, $p['count']), 'Write your own words for “'.$p['label'].'”',
                'This page has '.$p['count'].' parts, so it is one of your best chances to rank. Open it, press “Write a draft for me”, check the draft and save.', route('admin.seo.pages.edit', ['path' => $p['path']]), 'Edit the page');
        }

        return $out;
    }

    /** Finished jobs per recent week, oldest first: [['week' => Carbon, 'done' => 3, 'total' => 5], …]. */
    public static function history(int $weeks = 6): Collection
    {
        return SeoTask::where('week', '>=', now()->startOfWeek()->subWeeks($weeks - 1)->toDateString())
            ->get()->groupBy(fn ($t) => \Illuminate\Support\Carbon::parse($t->week)->toDateString())
            ->map(fn ($tasks, $w) => ['week' => \Illuminate\Support\Carbon::parse($w), 'done' => $tasks->whereNotNull('done_at')->count(), 'total' => $tasks->count()])
            ->sortKeys()->values();
    }
}
