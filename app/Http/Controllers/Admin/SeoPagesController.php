<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AdminTools;
use App\Http\Controllers\Controller;
use App\Models\SeoPage;
use App\Services\AI\AiClient;
use App\Services\Seo\LandingPages;
use App\Support\Seo\Landing;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Admin → SEO → Pages: every vehicle, category and brand page, and an editor to put the owner's own
 * words on the important ones (with a live checklist, a Google preview and an AI first draft).
 * Blank fields keep the automatic text.
 */
class SeoPagesController extends Controller
{
    use AdminTools;

    public function index(Request $request, LandingPages $pages)
    {
        $q = trim((string) $request->query('q'));
        $type = (string) $request->query('type');
        $custom = SeoPage::pluck('updated_at', 'path');

        $all = $pages->all()
            ->when($q !== '', fn ($c) => $c->filter(fn ($p) => str_contains(mb_strtolower($p['label'].' '.$p['path']), mb_strtolower($q))))
            ->when(array_key_exists($type, Landing::TYPES), fn ($c) => $c->where('type', $type))
            ->when($request->boolean('custom'), fn ($c) => $c->filter(fn ($p) => isset($custom[$p['path']])))
            ->sortByDesc('count')->values();

        $page = max(1, (int) $request->integer('page', 1));
        $list = new LengthAwarePaginator($all->forPage($page, 50)->values(), $all->count(), 50, $page, ['path' => $request->url(), 'query' => $request->query()]);

        $everything = $pages->all();

        return view('admin.seo.pages', [
            'list' => $list,
            'custom' => $custom,
            'q' => $q,
            'type' => $type,
            'min' => $pages->minIndex(),
            'site' => \App\Support\Seo\Seo::siteUrl(),
            'totals' => [
                'pages' => $everything->count(),
                'google' => $everything->where('count', '>=', $pages->minIndex())->count(),
                'custom' => $custom->count(),
            ],
        ]);
    }

    public function edit(Request $request, LandingPages $pages)
    {
        $landing = $this->landing($request, $pages);
        $stats = $pages->stats($landing);

        return view('admin.seo.page-edit', [
            'landing' => $landing,
            'own' => SeoPage::where('path', $landing->path())->first(),
            'auto' => $pages->auto($landing, $stats),
            'stats' => $stats,
            'count' => $pages->count($landing),
            'indexable' => $pages->isIndexable($landing),
            'min' => $pages->minIndex(),
            'aiReady' => app(AiClient::class)->isConfigured(),
        ]);
    }

    public function update(Request $request, LandingPages $pages)
    {
        $landing = $this->landing($request, $pages);
        $data = $request->validate([
            'title' => 'nullable|string|max:120',
            'meta_description' => 'nullable|string|max:300',
            'heading' => 'nullable|string|max:120',
            'intro' => 'nullable|string|max:6000',
        ]);
        // Plain text only: the page prints it escaped, but nothing marked up should be stored either.
        $data = array_map(fn ($v) => ($v = trim(strip_tags((string) $v))) === '' ? null : $v, $data);

        if (array_filter($data) === []) {
            SeoPage::where('path', $landing->path())->delete();
            $message = 'Back to the automatic text.';
        } else {
            SeoPage::updateOrCreate(['path' => $landing->path()], $data + ['updated_by' => $request->user()->id]);
            $message = 'Saved. The page shows your words now.';
        }
        $this->audit('Edited SEO page '.$landing->path(), null, ['fields' => array_keys(array_filter($data))]);

        return redirect()->route('admin.seo.pages.edit', ['path' => $landing->path()])->with('success', $message);
    }

    /** An AI first draft, returned to the editor (never saved by itself). */
    public function draft(Request $request, LandingPages $pages, AiClient $ai)
    {
        $landing = $this->landing($request, $pages);
        if (! $ai->isConfigured()) {
            return response()->json(['message' => 'The AI writer is not set up on this site.'], 422);
        }
        if (RateLimiter::tooManyAttempts('seo-draft:'.$request->user()->id, 30)) {
            return response()->json(['message' => 'That is a lot of drafts for one hour. Try again a bit later.'], 429);
        }
        RateLimiter::hit('seo-draft:'.$request->user()->id, 3600);

        $stats = $pages->stats($landing);
        $titles = $pages->query($landing)->reorder()->latest('products.id')->limit(12)->pluck('title')
            ->map(fn ($t) => \Illuminate\Support\Str::limit(strip_tags($t), 90))->all();
        $facts = [
            'page_about' => $landing->keyword(),
            'must_mention' => $landing->focus(),
            'live_listings' => $stats['count'],
            'price_from' => $stats['min'], 'price_to' => $stats['max'],
            'independent_us_sellers' => $stats['sellers'],
            'popular_part_types' => $stats['categories'],
            'model_years_covered' => $stats['years'],
            'example_listing_titles' => $titles,
            'promises' => ['Fit Guarantee: if a part does not fit, the buyer is covered', 'Sellers are independent US businesses'],
        ];

        $out = $ai->completeJson(
            'You write search-engine text for Panmotive, a US online marketplace for car parts. Write plain, helpful, honest English for car owners. '
            .'Use only the facts given: never invent prices, brands, part names, stock, shipping times or guarantees. No ALL CAPS, no emoji, no exclamation marks, '
            .'and no "best", "cheapest" or "#1" claims.',
            "Facts about the page:\n".json_encode($facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n\n"
            .'Return JSON with: "title" (35-60 characters, includes every must_mention phrase, do not add "Panmotive"), '
            .'"description" (130-155 characters, includes the must_mention phrases, invites the click), '
            .'"heading" (under 70 characters, includes the must_mention phrases), '
            .'"intro" (120-180 words, two or three short paragraphs separated by a blank line, mentions the must_mention phrases naturally, helps a buyer choose).',
            900,
        );
        $draft = array_map(fn ($v) => trim(strip_tags((string) $v)), array_intersect_key($out, array_flip(['title', 'description', 'heading', 'intro'])));
        if (count(array_filter($draft)) < 4) {
            return response()->json(['message' => 'The AI writer did not answer properly. Try again.'], 422);
        }

        return response()->json($draft);
    }

    private function landing(Request $request, LandingPages $pages): Landing
    {
        $landing = $pages->fromPath((string) $request->input('path'));
        abort_if(! $landing, 404);

        return $landing;
    }
}
