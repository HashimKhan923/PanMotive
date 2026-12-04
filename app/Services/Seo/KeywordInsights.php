<?php

namespace App\Services\Seo;

use App\Models\SearchLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Admin → SEO → Keywords: what shoppers search for on Panmotive (and on Google, once connected),
 * which searches find nothing, and which Panmotive page should win each search.
 */
class KeywordInsights
{
    private const STOP = ['for', 'the', 'a', 'an', 'and', 'of', 'to', 'with', 'in', 'on', 'parts', 'part', 'oem', 'new', 'car', 'auto'];

    private ?array $index = null;

    public function __construct(private LandingPages $pages) {}

    /** Site-search numbers for the last $days days. */
    public function siteSearches(int $days): array
    {
        $since = now()->subDays($days);
        $rows = SearchLog::where('created_at', '>=', $since)
            ->groupBy('query')
            ->select('query', DB::raw('COUNT(*) AS searches'), DB::raw('MAX(results) AS most_results'), DB::raw('AVG(results) AS avg_results'),
                DB::raw('COUNT(clicked_product_id) AS clicks'), DB::raw('MAX(created_at) AS last_seen'))
            ->orderByDesc('searches')->limit(2000)->get()
            ->map(fn ($r) => [
                'query' => $r->query, 'searches' => (int) $r->searches, 'results' => (int) round((float) $r->avg_results),
                'found' => (int) $r->most_results > 0, 'clicks' => (int) $r->clicks, 'last' => $r->last_seen,
            ]);

        $total = (int) SearchLog::where('created_at', '>=', $since)->count();

        return [
            'total' => $total,
            'unique' => $rows->count(),
            'zeroShare' => $total ? SearchLog::where('created_at', '>=', $since)->where('results', 0)->count() / $total : 0,
            'clickShare' => $total ? SearchLog::where('created_at', '>=', $since)->whereNotNull('clicked_product_id')->count() / $total : 0,
            'top' => $rows->take(30)->values()->all(),
            'zero' => $rows->reject(fn ($r) => $r['found'])->take(30)->values()->all(),
            'noClick' => $rows->filter(fn ($r) => $r['found'] && $r['clicks'] === 0 && $r['searches'] >= 2)->take(20)->values()->all(),
        ];
    }

    /**
     * The Panmotive page that should win a search, e.g. "civic headlights 2018" →
     * /parts/honda/civic/2018/headlights. Null when nothing matches well enough.
     *
     * @return array{path: string, label: string, count: int}|null
     */
    public function bestPage(string $query): ?array
    {
        $words = $this->words($query);
        if (! $words) {
            return null;
        }
        $best = null;
        $bestScore = 0;
        foreach ($this->index() as $page) {
            $matched = count(array_intersect($words, $page['words']));
            if ($matched === 0 || $matched < (int) ceil(count($words) / 2)) {
                continue;
            }
            $score = $matched * 2 - count(array_diff($page['words'], $words));
            if ($score > $bestScore || ($score === $bestScore && $best && $page['count'] > $best['count'])) {
                [$best, $bestScore] = [$page, $score];
            }
        }

        return $best ? ['path' => $best['path'], 'label' => $best['label'], 'count' => $best['count']] : null;
    }

    /** @param  Collection|array  $rows  rows with a 'query' or 'key' field → same rows plus 'page' */
    public function withBestPages(Collection|array $rows, string $field = 'query'): array
    {
        return collect($rows)->map(fn ($r) => $r + ['page' => $this->bestPage((string) $r[$field])])->all();
    }

    private function index(): array
    {
        return $this->index ??= $this->pages->all()
            ->map(fn ($p) => $p + ['words' => $this->words($p['label'])])
            ->filter(fn ($p) => $p['words'] !== [])->values()->all();
    }

    /** Lower-case words without filler or plural "s": "LED Headlights for Civic" → [led, headlight, civic]. */
    private function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($text), $m);

        return array_values(array_unique(array_map(
            fn ($w) => mb_strlen($w) > 3 ? preg_replace('/(?<!s)s$/u', '', $w) : $w,
            array_filter($m[0], fn ($w) => mb_strlen($w) >= 2 && ! in_array($w, self::STOP, true)),
        )));
    }
}
