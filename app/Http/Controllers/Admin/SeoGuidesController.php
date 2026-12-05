<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AdminTools;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\GuideController;
use App\Models\Guide;
use App\Models\Product;
use App\Services\AI\AiClient;
use App\Services\Seo\GuideIdeas;
use App\Services\Seo\LandingPages;
use App\Support\Html\DescriptionSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Admin → SEO → Guides: write, preview and publish how-to articles, with ideas and an AI first draft. */
class SeoGuidesController extends Controller
{
    use AdminTools;

    public function index(GuideIdeas $ideas)
    {
        return view('admin.seo.guides', [
            'guides' => Guide::latest('updated_at')->get(),
            'ideas' => $ideas->suggest(),
        ]);
    }

    public function create(Request $request, LandingPages $pages)
    {
        $guide = new Guide([
            'title' => (string) $request->query('title'),
            'focus_keyword' => (string) $request->query('keyword'),
            'parts_path' => (string) $request->query('parts_path') ?: null,
        ]);

        return $this->form($guide, $pages);
    }

    public function edit(Guide $guide, LandingPages $pages)
    {
        return $this->form($guide, $pages);
    }

    private function form(Guide $guide, LandingPages $pages)
    {
        return view('admin.seo.guide-edit', [
            'guide' => $guide,
            'partPages' => $pages->indexable()->sortByDesc('count')->take(300)->values(),
            'aiReady' => app(AiClient::class)->isConfigured(),
        ]);
    }

    public function store(Request $request)
    {
        $guide = new Guide;
        $this->save($request, $guide);
        $this->audit('Created guide: '.$guide->title, $guide);

        return redirect()->route('admin.seo.guides.edit', $guide)->with('success', $guide->isPublished() ? 'Guide published.' : 'Draft saved.');
    }

    public function update(Request $request, Guide $guide)
    {
        $this->save($request, $guide);
        $this->audit('Updated guide: '.$guide->title, $guide);

        return redirect()->route('admin.seo.guides.edit', $guide)->with('success', $guide->isPublished() ? 'Saved. The guide is live.' : 'Draft saved.');
    }

    public function destroy(Guide $guide)
    {
        if ($guide->cover_path) {
            Storage::disk('public')->delete($guide->cover_path);
        }
        if ($guide->published_at) {
            \App\Models\Redirect::point('/guides/'.$guide->slug, '/guides', 301, 'guide', auth()->id());   // a deleted live guide → the guides list
        }
        $guide->delete();
        $this->forgetSitemap();
        $this->audit('Deleted guide: '.$guide->title);

        return redirect()->route('admin.seo.guides')->with('success', 'Guide deleted.');
    }

    /** What the guide looks like on the shop, even as a draft. Never indexed. */
    public function preview(Guide $guide, LandingPages $pages)
    {
        $data = app(GuideController::class)->viewData($guide, $pages);
        \App\Support\Seo\Seo::page()->noindex();

        return response()->view('storefront.guides.show', $data)->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /** AI first draft of the whole article, returned to the editor (never saved by itself). */
    public function draft(Request $request, LandingPages $pages, AiClient $ai)
    {
        $data = $request->validate(['title' => 'required|string|max:160', 'keyword' => 'nullable|string|max:120', 'parts_path' => 'nullable|string|max:191']);
        if (! $ai->isConfigured()) {
            return response()->json(['message' => 'The AI writer is not set up on this site.'], 422);
        }
        if (RateLimiter::tooManyAttempts('guide-draft:'.$request->user()->id, 15)) {
            return response()->json(['message' => 'That is a lot of drafts for one hour. Try again a bit later.'], 429);
        }
        RateLimiter::hit('guide-draft:'.$request->user()->id, 3600);

        $facts = ['guide_title' => $data['title'], 'main_search_words' => $data['keyword'] ?: $data['title']];
        if (($landing = $data['parts_path'] ? $pages->fromPath($data['parts_path']) : null) && $pages->count($landing) > 0) {
            $s = $pages->stats($landing);
            $facts += [
                'parts_we_sell' => $landing->keyword(), 'live_listings' => $s['count'], 'price_from' => $s['min'], 'price_to' => $s['max'],
                'example_listing_titles' => $pages->query($landing)->reorder()->latest('products.id')->limit(10)->pluck('title')->map(fn ($t) => Str::limit(strip_tags($t), 90))->all(),
            ];
        }

        $out = $ai->completeJson(
            'You write helpful how-to guides for Panmotive, a US online marketplace for car parts. Audience: everyday car owners, not mechanics. '
            .'Write plain, practical, honest English. Never invent part numbers, torque values, prices, specifications or legal claims; when a detail depends on the exact car, '
            .'tell the reader to check the owner\'s manual or the listing\'s fitment. Mention safety where it matters (battery, jacks, airbags, brakes). '
            .'No ALL CAPS, no emoji, no "best", "cheapest" or "#1" claims about Panmotive.',
            "Facts:\n".json_encode($facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n\n"
            .'Return JSON with: "seo_title" (35-60 characters, includes the main search words), '
            .'"excerpt" (130-155 characters, includes the main search words), '
            .'"body_html" (700-1100 words of HTML using ONLY <h2>, <h3>, <p>, <ul>, <ol>, <li>, <strong>; start with a short intro paragraph that uses the main search words; '
            .'4-6 <h2> sections such as what to check before buying, how fitment works, step-by-step install, common mistakes; end with a short summary. No <h1>, no links, no images).',
            3000,
        );
        $body = app(DescriptionSanitizer::class)->sanitize((string) ($out['body_html'] ?? ''), 200000);
        if (! $body || empty($out['seo_title']) || empty($out['excerpt'])) {
            return response()->json(['message' => 'The AI writer did not answer properly. Try again.'], 422);
        }

        return response()->json([
            'seo_title' => Str::limit(strip_tags((string) $out['seo_title']), 120, ''),
            'excerpt' => Str::limit(strip_tags((string) $out['excerpt']), 300, ''),
            'body' => $body,
        ]);
    }

    private function save(Request $request, Guide $guide): void
    {
        $data = $request->validate([
            'title' => 'required|string|max:160',
            'slug' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9-]*$/', Rule::unique('guides', 'slug')->ignore($guide->id)],
            'seo_title' => 'nullable|string|max:120',
            'excerpt' => 'nullable|string|max:300',
            'focus_keyword' => 'nullable|string|max:120',
            'body' => 'nullable|string|max:200000',
            'parts_path' => ['nullable', 'string', 'max:191', 'regex:#^/(parts|brands)/[a-z0-9/-]+$#'],
            'status' => 'required|in:draft,published',
            'cover' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120|dimensions:min_width=800,min_height=400',
            'remove_cover' => 'nullable|boolean',
        ], ['cover.dimensions' => 'The cover picture must be at least 800 × 400 pixels.', 'parts_path.regex' => 'Pick a parts page from the list.']);

        $data += array_fill_keys(['slug', 'seo_title', 'excerpt', 'focus_keyword', 'body', 'parts_path'], null);
        $slug = Str::slug($data['slug'] ?: $data['title']) ?: 'guide';
        $base = $slug;
        for ($i = 2; Guide::where('slug', $slug)->whereKeyNot($guide->id)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        $guide->fill([
            'title' => strip_tags($data['title']),
            'slug' => $slug,
            'seo_title' => $data['seo_title'] ? strip_tags($data['seo_title']) : null,
            'excerpt' => $data['excerpt'] ? strip_tags($data['excerpt']) : null,
            'focus_keyword' => $data['focus_keyword'] ? strip_tags($data['focus_keyword']) : null,
            'body' => app(DescriptionSanitizer::class)->sanitize((string) ($data['body'] ?? ''), 200000),
            'parts_path' => $data['parts_path'] ?: null,
            'status' => $data['status'],
            'updated_by' => $request->user()->id,
        ]);
        if ($data['status'] === 'published' && ! $guide->published_at) {
            $guide->published_at = now();
        }

        // A live guide whose address changes keeps its Google ranking: the old address forwards.
        $oldSlug = $guide->exists && $guide->getOriginal('published_at') ? $guide->getOriginal('slug') : null;

        $old = $guide->cover_path;
        if ($request->hasFile('cover')) {
            $guide->cover_path = $request->file('cover')->store('guides', 'public');
        } elseif ($request->boolean('remove_cover')) {
            $guide->cover_path = null;
        }
        $guide->save();
        if ($old && $old !== $guide->cover_path) {
            Storage::disk('public')->delete($old);
        }
        if ($guide->isPublished() || $guide->getOriginal('published_at')) {
            \App\Services\Seo\IndexNow::queue(route('guides.show', $guide->slug));   // new, changed or unpublished guide
        }
        if ($oldSlug && $oldSlug !== $guide->slug) {
            \App\Models\Redirect::point('/guides/'.$oldSlug, '/guides/'.$guide->slug, 301, 'guide', $request->user()->id);
        }
        $this->forgetSitemap();
    }

    private function forgetSitemap(): void
    {
        Cache::forget('sitemap.pages.1.v'.Product::catalogVersion());
        Cache::forget('sitemap.index.v'.Product::catalogVersion());
    }
}
