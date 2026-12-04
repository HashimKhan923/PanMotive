<?php

namespace App\Http\Controllers\Seo;

use App\Http\Controllers\Controller;
use App\Support\Seo\Seo;

/**
 * robots.txt — which parts of the site search engine robots may visit. The seller portal and admin
 * are closed completely; on the shop only private/utility pages are closed. Public pages that must
 * stay out of results (sorted lists, sign-in…) are left open on purpose: robots have to be able to
 * visit them to read their "noindex" tag.
 */
class RobotsController extends Controller
{
    /** Private or utility paths on the shop: nothing there for search results. */
    public const BLOCKED = [
        '/cart', '/checkout', '/account', '/orders', '/wallet', '/wishlist', '/compare', '/messages',
        '/subscriptions', '/dashboard', '/profile', '/track', '/affiliate/', '/search/suggest', '/livewire/',
        '/api/', '/sanctum/', '/horizon', '/stripe/', '/e/', '/m/', '/email/', '/sp/', '/a/', '/go/',
        '/confirm-password', '/verify-email', '/reset-password', '/storage/', '/*?*sort=',
    ];

    public function __invoke()
    {
        $lines = Seo::isPortalHost()
            ? ['# The seller portal and admin are private.', 'User-agent: *', 'Disallow: /']
            : array_merge(
                ['User-agent: *'],
                array_map(fn ($p) => 'Disallow: '.$p, self::BLOCKED),
                ['', 'Sitemap: '.Seo::siteUrl().'/sitemap.xml'],
            );

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8'])
            ->header('Cache-Control', 'public, max-age=3600');
    }
}
