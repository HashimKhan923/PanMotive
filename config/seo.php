<?php

/*
| SEO settings. Everything here is edited in Admin → SEO → Setup (stored as platform settings),
| so the owner never needs a deploy. These are only the starting values.
*/
return [
    // Gambling-spam searches Google tied to the site while the old server was hacked (Dec 5–9, 2026).
    // Hidden from the SEO dashboard and taken out of its totals. Matched case-insensitively, anywhere in the search.
    'spam_queries' => ['sultan', 'suktan', 'play77', 'pay77', 'mpo303', 'ratu303', 'togel', 'angka keluar', 'gacor', 'judi', 'slot77', 'slot online'],

    // Search engine ownership checks (the "content" value of the meta tag each tool gives you).
    'google_verification' => env('SEO_GOOGLE_VERIFICATION', ''),
    'bing_verification' => env('SEO_BING_VERIFICATION', ''),

    // Who Panmotive is — shown by Google next to results and in the knowledge panel.
    'org_name' => 'Panmotive',
    'org_logo' => '',            // full https:// address of a square logo (blank = the site icon)
    'support_email' => 'support@panmotive.com',
    'facebook_url' => '',
    'instagram_url' => '',
    'youtube_url' => '',
    'x_url' => '',
    'default_share_image' => '',  // picture used when a page has no photo of its own

    // Top-level categories whose parts never need vehicle fitment for Google (wheels go by bolt
    // pattern, tires by size; towels, tools and stickers fit everything).
    'fitment_optional_roots' => ['wheels-tires', 'car-care', 'tools-equipment', 'fluids-chemicals', 'accessories'],

    // Vehicle, category and brand pages (/parts/honda/civic/2018/headlights, /brands/yofer).
    // A page exists while it has at least one live listing; it is offered to Google (sitemap,
    // "index") only from this many listings, so Google never sees thin, near-empty pages.
    'landing_min_index' => 2,

    // IndexNow: tell Bing & co. about changed pages straight away (live site only).
    'indexnow' => [
        'enabled' => (bool) env('SEO_INDEXNOW', env('APP_ENV') === 'production'),
    ],
    'indexnow_key' => '',   // made automatically on first use (App\Services\Seo\IndexNow)

    // Where the Monthly SEO Report is emailed on the 3rd of each month (blank = no email).
    'report_email' => '',

    // Google Search Console: the property the dashboard reads ("sc-domain:panmotive.com" or
    // "https://panmotive.com/"). The robot's key file is stored encrypted, never in config.
    'gsc_property' => '',

    // Site Health check-up. On the live server pages are fetched straight from this machine
    // (127.0.0.1) so the check never goes out through Cloudflare.
    'health' => [
        'resolve_ip' => env('SEO_HEALTH_RESOLVE_IP', env('APP_ENV') === 'production' ? '127.0.0.1' : null),
        'max_pages' => 200,     // pages read in full (titles, descriptions, links)
        'max_links' => 300,     // extra internal links checked for "does it open?"
        'slow_ms' => 1500,      // slower than this = a slow page
        'pause_ms' => 100,      // gap between requests so the check never strains the site
    ],

    // Setup wizard ticks ("1" once the owner confirms the step in the outside tool).
    'wizard' => [
        'gsc_verified' => '',
        'sitemap_submitted' => '',
        'bing_done' => '',
        'merchant_done' => '',
    ],
];
