<?php

namespace App\Http\Middleware;

use App\Support\Seo\Seo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells search engines what they may index, as an HTTP header (works for every layout, file and
 * redirect, not just shop pages):
 *  - the seller portal and admin: never indexed, links not followed;
 *  - private shop pages (cart, checkout, account, sign-in…): not indexed, links followed;
 *  - public shop pages: no header — the page's own robots tag decides (filters/sorts say noindex).
 */
class SeoRobotsHeader
{
    private const NEVER_TAGGED = ['robots', 'sitemap', 'sitemap.*', 'feeds.*'];

    public function handle(Request $request, Closure $next): Response
    {
        // Fresh SEO state for every request (matters for tests and long-running workers).
        app()->forgetInstance(Seo::class);

        $response = $next($request);

        $name = (string) $request->route()?->getName();
        if (\Illuminate\Support\Str::is(self::NEVER_TAGGED, $name) || $response->headers->has('X-Robots-Tag')) {
            return $response;
        }

        if (Seo::isPortalHost()) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        } elseif (! in_array($name, Seo::INDEXABLE_ROUTES, true) && ! str_starts_with($name, 'seo.public.')) {
            $response->headers->set('X-Robots-Tag', 'noindex, follow');
        }

        return $response;
    }
}
