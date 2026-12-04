<?php

namespace App\Services\Seo;

use App\Models\Guide;
use App\Support\Seo\Landing;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Guide ideas for the owner: real questions people typed (Google and Panmotive's own search box),
 * then evergreen buying guides for the pages with the most parts. Ideas already covered by a
 * guide are left out.
 */
class GuideIdeas
{
    private const QUESTION = '/\b(how|what|which|why|when|can|does|do|is|vs|versus|best|size|install|installing|replace|replacing|fix|wiring|symptoms?|guide|difference|fit)\b/i';

    public function __construct(private SearchConsole $gsc, private KeywordInsights $keywords, private LandingPages $pages) {}

    /** @return Collection<int, array{title: string, why: string, keyword: string, parts_path: ?string}> */
    public function suggest(int $limit = 12): Collection
    {
        $ideas = collect();

        if ($this->gsc->connected()) {
            try {
                foreach ($this->gsc->report(28)['allQueries'] ?? [] as $q) {
                    if (preg_match(self::QUESTION, $q['key'])) {
                        $ideas->push($this->idea(Str::ucfirst($q['key']), 'Google showed Panmotive '.number_format($q['impressions']).' times for this question last month.', $q['key'], 1000 + $q['impressions']));
                    }
                }
            } catch (\Throwable) {
                // Ideas from Google are a bonus; the rest still works.
            }
        }

        foreach ($this->keywords->siteSearches(90)['top'] as $s) {
            if (preg_match(self::QUESTION, $s['query']) && $s['searches'] >= 2) {
                $ideas->push($this->idea(Str::ucfirst($s['query']), $s['searches'].' shoppers asked this in Panmotive\'s search box.', $s['query'], 500 + $s['searches'] * 10));
            }
        }

        foreach ($this->pages->indexable()->whereIn('type', ['model_category', 'category', 'model'])->sortByDesc('count')->take(10) as $p) {
            $landing = $this->pages->fromPath($p['path']);
            if (! $landing) {
                continue;
            }
            [$title, $keyword] = match ($landing->type) {
                'model_category' => ['How to choose '.Landing::lowerName(Landing::partName($landing->category->name)).' for your '.$landing->vehicle(), $landing->keyword()],
                'category' => [Landing::partName($landing->category->name).' buying guide: what to check before you buy', Landing::lowerName(Landing::partName($landing->category->name))],
                default => ['Best upgrades for the '.$landing->vehicle().': where to start', $landing->vehicle().' upgrades'],
            };
            $ideas->push($this->idea($title, 'You have '.$p['count'].' parts here; a helpful guide sends readers straight to them.', $keyword, $p['count'], $p['path']));
        }

        $existing = Guide::pluck('title')->map(fn ($t) => mb_strtolower($t))->all();

        return $ideas->unique(fn ($i) => mb_strtolower($i['keyword']))
            ->reject(fn ($i) => collect($existing)->contains(fn ($t) => str_contains($t, mb_strtolower($i['keyword']))))
            ->sortByDesc('score')->take($limit)->values()
            ->map(fn ($i) => array_merge($i, ['parts_path' => $i['parts_path'] ?? $this->keywords->bestPage($i['keyword'])['path'] ?? null]));
    }

    private function idea(string $title, string $why, string $keyword, int $score, ?string $path = null): array
    {
        return ['title' => Str::limit($title, 150, ''), 'why' => $why, 'keyword' => Str::limit($keyword, 120, ''), 'score' => $score, 'parts_path' => $path];
    }
}
