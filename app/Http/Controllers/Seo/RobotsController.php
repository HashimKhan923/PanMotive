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

    /**
     * Robots that collect pages to train AI models (not search engines). Kept out, as Cloudflare's
     * managed robots.txt did before this file replaced it. Search robots (Googlebot, Bingbot) and
     * AI search assistants that link back (OAI-SearchBot, PerplexityBot) are still welcome.
     */
    public const AI_TRAINING_BOTS = [
        'GPTBot', 'Google-Extended', 'GoogleOther', 'Google-CloudVertexBot', 'ClaudeBot', 'Claude-Web', 'anthropic-ai',
        'CCBot', 'Applebot-Extended', 'Bytespider', 'meta-externalagent', 'cohere-ai', 'Diffbot', 'omgili',
        'MistralAI-Training', 'Amazonbot',
    ];

    public function __invoke()
    {
        $lines = Seo::isPortalHost()
            ? ['# The seller portal and admin are private.', 'User-agent: *', 'Disallow: /']
            : array_merge(
                ['User-agent: *'],
                array_map(fn ($p) => 'Disallow: '.$p, self::BLOCKED),
                ['', '# AI training robots (not search engines) stay out.'],
                array_map(fn ($b) => 'User-agent: '.$b, self::AI_TRAINING_BOTS),
                ['Disallow: /'],
                ['', 'Sitemap: '.Seo::siteUrl().'/sitemap.xml'],
            );

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8'])
            ->header('Cache-Control', 'public, max-age=3600');
    }
}
