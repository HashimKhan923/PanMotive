<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AdminTools;
use App\Http\Controllers\Controller;
use App\Models\Guide;
use App\Models\NotFoundLog;
use App\Models\Redirect;
use App\Services\Seo\DuplicateGroups;
use App\Services\Seo\KeywordInsights;
use App\Services\Seo\LandingPages;
use Illuminate\Http\Request;

/** Admin → SEO → Redirects: forward old addresses, with suggestions from real "page not found" visits. */
class SeoRedirectsController extends Controller
{
    use AdminTools;

    public function index(KeywordInsights $keywords, LandingPages $pages, DuplicateGroups $dupes)
    {
        $missing = NotFoundLog::where('ignored', false)->where('last_seen_at', '>=', now()->subDays(90))
            ->orderByDesc('hits')->limit(50)->get()
            ->each(fn ($l) => $l->suggestion = $this->suggest($l->path, $keywords, $pages));

        return view('admin.seo.redirects', [
            'redirects' => Redirect::latest('id')->get(),
            'missing' => $missing,
            'dupes' => $dupes->summary(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'from' => 'required|string|max:500',
            'to' => 'required|string|max:500',
            'status_code' => 'nullable|in:301,302',
            'source' => 'nullable|in:manual,suggested',
        ]);
        $r = Redirect::point($data['from'], $data['to'], (int) ($data['status_code'] ?? 301), $data['source'] ?? 'manual', $request->user()->id);
        $this->audit('Added a redirect', $r, ['from' => $r->from_path, 'to' => $r->to_path]);

        return back()->with('success', 'Visitors to '.$r->from_path.' now go to '.$r->to_path.'.');
    }

    public function destroy(Redirect $redirect)
    {
        $redirect->delete();
        $this->audit('Removed a redirect', null, ['from' => $redirect->from_path, 'to' => $redirect->to_path]);

        return back()->with('success', 'Redirect removed.');
    }

    public function ignore(NotFoundLog $log)
    {
        $log->update(['ignored' => true]);

        return back()->with('success', 'Hidden from the list.');
    }

    /** The best new home for a missing address: the matching guide, vehicle/category page, or the shop. */
    private function suggest(string $path, KeywordInsights $keywords, LandingPages $pages): ?string
    {
        if (preg_match('#^/guides/(.+)$#', $path, $m)) {
            $words = str_replace('-', ' ', $m[1]);
            $guide = Guide::published()->get(['slug', 'title'])
                ->sortByDesc(fn ($g) => similar_text(mb_strtolower($g->title), $words))->first();

            return $guide ? '/guides/'.$guide->slug : '/guides';
        }
        // /parts/… that lost its listings or a mistyped piece: the nearest page that exists.
        if (preg_match('#^/parts/(.+)$#', $path, $m)) {
            $segments = explode('/', $m[1]);
            while ($segments) {
                if (($l = $pages->resolve($segments)) && $pages->count($l) > 0) {
                    return $l->path();
                }
                array_pop($segments);
            }
        }
        $slug = preg_replace('#^/(products|p|shop|category|collections|product)/#', '', $path);
        if (str_starts_with($path, '/products/')) {
            $slug = preg_replace('/-[a-z0-9]{6}$/', '', $slug);   // listing addresses end in a random "-7xekfq"
        }
        $words = trim(preg_replace('/[^a-z0-9]+/', ' ', $slug));

        return $words !== '' ? ($keywords->bestPage($words)['path'] ?? '/shop') : '/shop';
    }
}
