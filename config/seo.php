<?php

/*
| SEO settings. Everything here is edited in Admin → SEO → Setup (stored as platform settings),
| so the owner never needs a deploy. These are only the starting values.
*/
return [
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

    // Setup wizard ticks ("1" once the owner confirms the step in the outside tool).
    'wizard' => [
        'gsc_verified' => '',
        'sitemap_submitted' => '',
        'bing_done' => '',
        'merchant_done' => '',
    ],
];
