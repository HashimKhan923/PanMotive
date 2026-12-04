<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser-side safety nets on every page:
 *  - CSP: no plugins/objects, no injected <base> tag, only our own sites may frame our pages, and
 *    everything loads over https. (A strict script allow-list comes later — Stripe, Livewire and
 *    Alpine need careful testing first.)
 *  - Permissions-Policy: no microphone; camera (VIN scan), location and payments only for us/Stripe.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response->headers->has('Content-Security-Policy')) {
            $domain = (string) config('app.domain');
            $ours = $domain !== '' ? "https://{$domain} https://*.{$domain}" : '';
            $response->headers->set('Content-Security-Policy', trim(implode('; ', array_filter([
                "base-uri 'self'",
                "object-src 'none'",
                trim("frame-ancestors 'self' {$ours}"),
                app()->environment('production') ? 'upgrade-insecure-requests' : null,
            ]))));
        }
        $response->headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(self), payment=(self "https://js.stripe.com"), usb=(), interest-cohort=()');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        if ($request->isSecure() && app()->isProduction()) {
            // Browsers remember: this site is HTTPS-only (stops downgrade / cookie-stealing on bad wifi).
            $response->headers->set('Strict-Transport-Security', 'max-age=15552000; includeSubDomains');
        }
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        return $response;
    }
}
