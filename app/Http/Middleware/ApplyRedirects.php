<?php

namespace App\Http\Middleware;

use App\Models\NotFoundLog;
use App\Models\Redirect;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shop requests only: forward old addresses saved in Admin → SEO → Redirects, and count the
 * addresses that end in "page not found" so the owner can forward them too. Runs before routing,
 * so it also catches addresses that no route matches.
 */
class ApplyRedirects
{
    public function handle(Request $request, Closure $next): Response
    {
        $shopHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $onShop = in_array(strtolower($request->getHost()), [$shopHost, 'www.'.$shopHost], true);
        if (! $onShop || ! in_array($request->method(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }

        // One address for the whole shop: www.<domain> served every page with its own canonical,
        // so Google saw two copies of the site. Page visits move to the bare domain for good.
        if (strtolower($request->getHost()) === 'www.'.$shopHost) {
            $query = $request->getQueryString();

            return redirect()->to(rtrim((string) config('app.url'), '/').$request->getPathInfo().($query ? '?'.$query : ''), 301);
        }

        $path = Redirect::normalisePath($request->getPathInfo());
        if ($path && ! Redirect::isProtected($path) && ($hit = Redirect::table()[$path] ?? null)) {
            DB::table('redirects')->where('from_path', $path)->update(['hits' => DB::raw('hits + 1'), 'last_hit_at' => now()]);
            $query = $request->getQueryString();

            return redirect()->to(rtrim((string) config('app.url'), '/').$hit[0].($query ? '?'.$query : ''), $hit[1]);
        }

        $response = $next($request);

        if ($response->getStatusCode() === 404 && $path && ! NotFoundLog::isJunk($path) && ! Redirect::isProtected($path)) {
            try {
                $log = NotFoundLog::firstOrNew(['path' => $path]);
                $log->hits = (int) $log->hits + 1;
                $log->last_seen_at = now();
                $ref = (string) $request->headers->get('referer');
                if ($ref !== '') {
                    $log->referrer = mb_substr($ref, 0, 300);
                }
                $log->save();
            } catch (\Throwable) {
                // Counting is a nice-to-have; never turn a 404 into a 500.
            }
        }

        return $response;
    }
}
