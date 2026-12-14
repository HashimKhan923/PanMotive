<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The old, hacked server (before the 2026-12-11 rebuild) showed Google gambling spam at links like
 * /?go=mpo303 and a fake sitemap at /?sitemap.xml. Those links answer "410 Gone" so Google drops
 * them for good. The shop itself never uses a "go" query value or "?sitemap.xml".
 */
class GoneSpamLinks
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            $raw = (string) $request->server('QUERY_STRING', '');
            if ($raw !== '' && (preg_match('/(^|&)go=/i', $raw) || preg_match('/^sitemap\.xml(&|$)/i', $raw))) {
                return response('This page is gone.', 410, [
                    'Content-Type' => 'text/plain; charset=utf-8',
                    'X-Robots-Tag' => 'noindex',
                    'Cache-Control' => 'public, max-age=86400',
                ]);
            }
        }

        return $next($request);
    }
}
