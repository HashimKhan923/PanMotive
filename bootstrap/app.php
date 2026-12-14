<?php

use App\Http\Middleware\EnforcePlatformAccess;
use App\Http\Middleware\EnsureSellerApproved;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsSeller;
use App\Http\Middleware\ResolveSellerActor;
use App\Http\Middleware\SellerAbility;
use App\Http\Middleware\SellerApiToken;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Spatie\Csp\AddCspHeaders;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Written by the browser so a refresh can render the right theme straight away.
        $middleware->encryptCookies(except: ['pm-theme']);

        // The site sits behind Cloudflare: take the visitor's real IP (rate limits, logs, fraud checks)
        // from the forwarded headers, but only when the request really came from Cloudflare or from the
        // server's own proxy. Anyone else's forged X-Forwarded-For is ignored.
        $middleware->trustProxies(
            at: \App\Support\Security\CloudflareIps::trusted(),
            headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR | \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO,
        );

        $middleware->alias([
            'seller' => EnsureUserIsSeller::class,
            'seller.approved' => EnsureSellerApproved::class,
            'seller.actor' => ResolveSellerActor::class,
            'seller.can' => SellerAbility::class,
            'admin' => EnsureUserIsAdmin::class,
            'seller.api' => SellerApiToken::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'webhooks/stripe',
            'webhooks/easypost',
            'webhooks/shopify',
            // RFC 8058 one-click unsubscribe: mail clients POST here without a session; the URL is signed.
            'm/unsubscribe/*',
            'email/stop/*',
        ]);

        // Old shop addresses → new ones (Admin → SEO → Redirects), and "page not found" counting.
        // Global, so it also sees addresses that match no route.
        $middleware->append(\App\Http\Middleware\ApplyRedirects::class);
        // Spam links left in Google by the old hacked server answer "410 Gone".
        $middleware->prepend(\App\Http\Middleware\GoneSpamLinks::class);

        $middleware->web(append: [EnforcePlatformAccess::class]);
        // Baseline browser protections on every page (the strict CSP below replaces its CSP when on).
        $middleware->web(append: [\App\Http\Middleware\SecurityHeaders::class]);
        // Link: preload headers for the CSS/JS Vite put on the page. Cloudflare turns them into "103 Early Hints",
        // so browsers start downloading those files while the page itself is still being built.
        $middleware->web(append: [\Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class]);
        // Search engines: portals never indexed, private shop pages "noindex, follow" (see App\Support\Seo\Seo).
        $middleware->web(append: [\App\Http\Middleware\SeoRobotsHeader::class]);

        // Content-Security-Policy on every web response. Off unless CSP_ENABLED=true;
        // then report-only until CSP_ENFORCE=true (see config/csp.php).
        if (env('CSP_ENABLED', false)) {
            $middleware->web(append: [AddCspHeaders::class]);
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
