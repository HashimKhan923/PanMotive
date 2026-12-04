<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Guide;
use App\Models\Product;
use App\Services\Seo\LandingPages;
use App\Support\Html\DescriptionSanitizer;
use App\Support\Seo\Seo;
use Illuminate\Support\Str;

/** panmotive.com/guides: how-to articles that answer car owners' questions and show the matching parts. */
class GuideController extends Controller
{
    public function index()
    {
        $guides = Guide::published()->latest('published_at')->paginate(12);
        abort_if($guides->isEmpty() && $guides->currentPage() > 1, 404);

        Seo::page()->canonical(route('guides.index', $guides->currentPage() > 1 ? ['page' => $guides->currentPage()] : []))
            ->breadcrumbs([['Home', route('home')], ['Guides', route('guides.index')]]);
        $guides->total() > 0 ? Seo::page()->index() : Seo::page()->noindex();

        return view('storefront.guides.index', compact('guides'));
    }

    public function show(string $slug, LandingPages $pages)
    {
        $guide = Guide::published()->where('slug', $slug)->firstOrFail();

        return view('storefront.guides.show', $this->viewData($guide, $pages));
    }

    /** Shared with the admin preview, so a draft looks exactly like the published page. */
    public function viewData(Guide $guide, LandingPages $pages): array
    {
        [$body, $toc] = self::bodyWithToc((string) $guide->body);

        $landing = $guide->parts_path ? $pages->fromPath($guide->parts_path) : null;
        $parts = collect();
        if ($landing && $pages->count($landing) > 0) {
            $parts = $pages->query($landing)->with('brand', 'seller.sellerProfile')->orderByDesc('products.quantity')->latest('products.id')->limit(8)->get();
            Product::primeForCards($parts);
        }

        $url = route('guides.show', $guide->slug);
        Seo::page()->canonical($url)->type('article')->image($guide->coverUrl())
            ->breadcrumbs([['Home', route('home')], ['Guides', route('guides.index')], [$guide->title, $url]])
            ->schema(array_filter([
                '@type' => 'Article',
                'headline' => Str::limit($guide->title, 110, ''),
                'description' => $guide->excerpt,
                'image' => $guide->coverUrl(),
                'datePublished' => $guide->published_at?->toAtomString(),
                'dateModified' => $guide->updated_at?->toAtomString(),
                'author' => ['@type' => 'Organization', 'name' => config('seo.org_name') ?: config('app.name'), 'url' => Seo::siteUrl()],
                'publisher' => ['@type' => 'Organization', 'name' => config('seo.org_name') ?: config('app.name'), 'logo' => ['@type' => 'ImageObject', 'url' => Seo::logo()]],
                'mainEntityOfPage' => $url,
            ]));
        $guide->isPublished() ? Seo::page()->index() : Seo::page()->noindex();

        return [
            'guide' => $guide,
            'body' => $body,
            'toc' => $toc,
            'landing' => $landing,
            'parts' => $parts,
            'related' => Guide::published()->whereKeyNot($guide->id)->latest('published_at')->limit(3)->get(),
        ];
    }

    /**
     * The guide's text made safe (same rules as listing descriptions), with an anchor on every
     * sub-heading so the "In this guide" list can jump to it.
     *
     * @return array{0: string, 1: list<array{id: string, text: string}>}
     */
    public static function bodyWithToc(string $html): array
    {
        $safe = (string) app(DescriptionSanitizer::class)->sanitize($html, 200000);
        $toc = [];
        $used = [];
        $safe = preg_replace_callback('#<h2>(.*?)</h2>#su', function ($m) use (&$toc, &$used) {
            $text = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5));
            $id = Str::slug($text) ?: 'section';
            $id = isset($used[$id]) ? $id.'-'.(++$used[$id]) : $id;
            $used[$id] ??= 1;
            $toc[] = ['id' => $id, 'text' => $text];

            return '<h2 id="'.e($id).'">'.$m[1].'</h2>';
        }, $safe) ?? $safe;

        return [$safe, $toc];
    }
}
