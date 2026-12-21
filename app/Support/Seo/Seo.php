<?php

namespace App\Support\Seo;

use Illuminate\Support\Str;

/**
 * One place that decides, for the page being shown, what search engines and social apps see:
 * the canonical address, whether Google may index it, the share picture and the structured data.
 *
 * Pages only say what is special about them (seo()->canonical(...), ->image(...), ->breadcrumbs(...)).
 * Everything else has a safe default: shop pages are indexable, private pages (cart, account,
 * checkout…) are not, and the seller portal and admin are never indexed at all.
 */
class Seo
{
    /** Public pages Google may index. Anything else on the shop gets "noindex, follow". */
    public const INDEXABLE_ROUTES = [
        'home', 'products.index', 'products.show', 'deals.index', 'sellers.show', 'pages.show',
        'plus.show', 'find-parts', 'fit-guarantee', 'returns-shipping', 'about', 'contact', 'privacy', 'terms', 'data-deletion',
        'landing.parts', 'landing.brand', 'guides.index', 'guides.show',
    ];

    /** This request's SEO settings (one per request). */
    public static function page(): static
    {
        return app(static::class);
    }

    private ?string $canonical = null;

    private ?string $robots = null;

    private ?string $image = null;

    private string $type = 'website';

    /** @var list<array{0: string, 1: string}> name, url */
    private array $breadcrumbs = [];

    /** @var list<array<string, mixed>> */
    private array $schemas = [];

    public function canonical(?string $url): static
    {
        $this->canonical = $url;

        return $this;
    }

    /** Keep the page out of Google's results, but let it follow the links on it. */
    public function noindex(): static
    {
        $this->robots = 'noindex, follow';

        return $this;
    }

    public function index(): static
    {
        $this->robots = self::INDEX;

        return $this;
    }

    public function image(?string $url): static
    {
        if ($url) {
            $this->image = $url;
        }

        return $this;
    }

    public function type(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    /** @param list<array{0: string, 1: string}> $crumbs [[name, url], ...] from Home to this page */
    public function breadcrumbs(array $crumbs): static
    {
        $this->breadcrumbs = array_values(array_filter($crumbs, fn ($c) => filled($c[0] ?? null) && filled($c[1] ?? null)));

        return $this;
    }

    /** @param array<string, mixed> $schema one schema.org object (without @context) */
    public function schema(array $schema): static
    {
        $this->schemas[] = $schema;

        return $this;
    }

    public const INDEX = 'index, follow, max-image-preview:large, max-snippet:-1';

    public function resolvedCanonical(): string
    {
        if ($this->canonical) {
            return $this->canonical;
        }

        // The page itself, without tracking/sort/filter extras. Page 2+ of a list keeps its page number.
        $url = url()->current();
        $page = (int) request()->query('page', 1);

        return $page > 1 ? $url.'?page='.$page : $url;
    }

    public function resolvedRobots(): string
    {
        if (self::isPortalHost()) {
            return 'noindex, nofollow';
        }
        if ($this->robots) {
            return $this->robots;
        }

        return in_array((string) request()->route()?->getName(), self::INDEXABLE_ROUTES, true)
            ? self::INDEX
            : 'noindex, follow';
    }

    public function resolvedImage(): ?string
    {
        return $this->image ?: (config('seo.default_share_image') ?: self::logo());
    }

    public function resolvedType(): string
    {
        return $this->type;
    }

    /** @return list<array<string, mixed>> every structured-data block for this page, ready to print */
    public function resolvedSchemas(): array
    {
        $out = $this->schemas;
        if (count($this->breadcrumbs) > 1) {
            $out[] = [
                '@type' => 'BreadcrumbList',
                'itemListElement' => collect($this->breadcrumbs)->values()->map(fn ($c, $i) => [
                    '@type' => 'ListItem', 'position' => $i + 1, 'name' => Str::limit(strip_tags($c[0]), 110), 'item' => $c[1],
                ])->all(),
            ];
        }

        return array_map(fn ($s) => ['@'.'context' => 'https://schema.org'] + $s, $out);
    }

    public static function isPortalHost(): bool
    {
        $domain = (string) config('app.domain');
        $host = strtolower(request()->getHost());

        return $domain !== '' && in_array($host, ['sell.'.$domain, 'admin.'.$domain], true);
    }

    public static function logo(): string
    {
        return config('seo.org_logo') ?: rtrim((string) config('app.url'), '/').'/apple-touch-icon.png';
    }

    public static function siteUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /** Who Panmotive is + the search box Google can show under the result. Home page only. */
    public static function siteSchemas(): array
    {
        $sameAs = array_values(array_filter([
            config('seo.facebook_url'), config('seo.instagram_url'), config('seo.youtube_url'), config('seo.x_url'),
        ]));

        return [
            array_filter([
                '@type' => 'Organization',
                '@id' => self::siteUrl().'/#organization',
                'name' => config('seo.org_name') ?: config('app.name'),
                'url' => self::siteUrl(),
                'logo' => self::logo(),
                'email' => config('seo.support_email') ?: null,
                'sameAs' => $sameAs ?: null,
                'contactPoint' => config('seo.support_email') ? [
                    '@type' => 'ContactPoint', 'contactType' => 'customer support',
                    'email' => config('seo.support_email'), 'areaServed' => 'US', 'availableLanguage' => 'English',
                ] : null,
            ]),
            [
                '@type' => 'WebSite',
                '@id' => self::siteUrl().'/#website',
                'name' => config('seo.org_name') ?: config('app.name'),
                'url' => self::siteUrl(),
                'publisher' => ['@id' => self::siteUrl().'/#organization'],
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => ['@type' => 'EntryPoint', 'urlTemplate' => self::siteUrl().'/shop?q={search_term_string}'],
                    'query-input' => 'required name=search_term_string',
                ],
            ],
        ];
    }
}
