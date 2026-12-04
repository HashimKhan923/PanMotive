<?php

namespace App\Services\Seo;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\SeoPage;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Support\Seo\Landing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Builds the vehicle, category and brand pages from live listings.
 *
 * One cached "map" (refreshed whenever the catalogue changes) knows how many live listings fit every
 * make, model, model year and part type. A page exists while it has at least one listing and is
 * offered to Google from config('seo.landing_min_index') listings. Titles, descriptions and intros
 * are written automatically from the facts; the owner can replace them in Admin → SEO → Pages.
 */
class LandingPages
{
    private ?array $map = null;

    public function minIndex(): int
    {
        return max(1, (int) config('seo.landing_min_index', 2));
    }

    // ---------------------------------------------------------------- finding a page

    /** /parts/{a}/{b?}/{c?}/{d?} → a page, or null when the address means nothing. */
    public function resolve(array $segments): ?Landing
    {
        $segments = array_values(array_filter($segments, fn ($s) => $s !== null && $s !== ''));
        [$a, $b, $c, $d] = array_pad($segments, 4, null);

        $make = VehicleMake::where('slug', $a)->first();
        if (! $make) {
            $category = $b === null ? Category::where('slug', $a)->where('is_active', true)->first() : null;

            return $category ? new Landing('category', category: $category) : null;
        }
        if ($b === null) {
            return new Landing('make', $make);
        }
        $model = VehicleModel::where('vehicle_make_id', $make->id)->where('slug', $b)->first();
        if (! $model) {
            return null;
        }
        if ($c === null) {
            return new Landing('model', $make, $model);
        }
        if (preg_match('/^(19|20)\d\d$/', $c)) {
            if ($d === null) {
                return new Landing('year', $make, $model, (int) $c);
            }
            $category = Category::where('slug', $d)->where('is_active', true)->first();

            return $category ? new Landing('year_category', $make, $model, (int) $c, $category) : null;
        }
        if ($d !== null) {
            return null;
        }
        $category = Category::where('slug', $c)->where('is_active', true)->first();

        return $category ? new Landing('model_category', $make, $model, category: $category) : null;
    }

    public function resolveBrand(string $slug): ?Landing
    {
        $brand = Brand::where('slug', $slug)->first();

        return $brand ? new Landing('brand', brand: $brand) : null;
    }

    public function fromPath(string $path): ?Landing
    {
        $path = '/'.trim(parse_url($path, PHP_URL_PATH) ?? '', '/');
        if (preg_match('#^/brands/([a-z0-9-]+)$#', $path, $m)) {
            return $this->resolveBrand($m[1]);
        }
        if (preg_match('#^/parts/(.+)$#', $path, $m) && substr_count($m[1], '/') <= 3) {
            return $this->resolve(explode('/', $m[1]));
        }

        return null;
    }

    // ---------------------------------------------------------------- counts

    public function count(Landing $l): int
    {
        $m = $this->map();
        $mk = $l->make?->id;
        $md = $l->model?->id;
        $cat = $l->category?->id;

        return (int) match ($l->type) {
            'make' => $m['make'][$mk] ?? 0,
            'model' => $m['model']["$mk/$md"] ?? 0,
            'year' => $m['year']["$mk/$md/{$l->year}"] ?? 0,
            'model_category' => $m['modelCat']["$mk/$md/$cat"] ?? 0,
            'year_category' => $m['yearCat']["$mk/$md/{$l->year}/$cat"] ?? 0,
            'category' => $m['category'][$cat] ?? 0,
            'brand' => $m['brand'][$l->brand->id] ?? 0,
        };
    }

    public function isIndexable(Landing $l): bool
    {
        return $this->count($l) >= $this->minIndex();
    }

    /** The live listings on a page. Vehicle pages only show parts the seller marked as fitting. */
    public function query(Landing $l): Builder
    {
        $q = Product::query()->listed()->original();

        if ($l->isVehicle()) {
            $q->whereHas('fitments', fn ($f) => $f->where('vehicles.vehicle_make_id', $l->make->id)
                ->when($l->model, fn ($f) => $f->where('vehicles.vehicle_model_id', $l->model->id))
                ->when($l->year, fn ($f) => $f->where('vehicles.year', $l->year)));
        }
        if ($l->category) {
            $q->whereIn('products.category_id', Category::where('parent_id', $l->category->id)->pluck('id')->push($l->category->id));
        }
        if ($l->brand) {
            $q->where('products.brand_id', $l->brand->id);
        }

        return $q;
    }

    /**
     * How many live listings fit each make / model / year / part type, plus category and brand
     * totals and the names and slugs needed to link them. One pass over the fitment table.
     */
    public function map(): array
    {
        return $this->map ??= Cache::remember('seo.landing.map.v'.Product::catalogVersion(), now()->addHours(6), function () {
            $parentOf = Category::where('is_active', true)->pluck('parent_id', 'id')->all();
            $sets = ['make' => [], 'model' => [], 'year' => [], 'modelCat' => [], 'yearCat' => []];

            $rows = Product::query()->listed()->original()->reorder()
                ->join('product_fitments as pf', 'pf.product_id', '=', 'products.id')
                ->join('vehicles as v', 'v.id', '=', 'pf.vehicle_id')
                ->distinct()
                ->select(['products.id as pid', 'products.category_id as cat', 'v.vehicle_make_id as mk', 'v.vehicle_model_id as md', 'v.year as yr'])
                ->toBase()->cursor();

            foreach ($rows as $r) {
                $cats = array_filter([$r->cat, $parentOf[$r->cat] ?? null], fn ($c) => $c && array_key_exists($c, $parentOf));
                $sets['make'][$r->mk][$r->pid] = true;
                $sets['model']["{$r->mk}/{$r->md}"][$r->pid] = true;
                $sets['year']["{$r->mk}/{$r->md}/{$r->yr}"][$r->pid] = true;
                foreach ($cats as $c) {
                    $sets['modelCat']["{$r->mk}/{$r->md}/$c"][$r->pid] = true;
                    $sets['yearCat']["{$r->mk}/{$r->md}/{$r->yr}/$c"][$r->pid] = true;
                }
            }
            $map = array_map(fn ($group) => array_map('count', $group), $sets);

            $byCat = Product::query()->listed()->original()->reorder()->selectRaw('products.category_id AS c, COUNT(*) AS n')
                ->groupBy('products.category_id')->pluck('n', 'c');
            $map['category'] = [];
            foreach ($byCat as $c => $n) {
                foreach (array_filter([$c, $parentOf[$c] ?? null]) as $id) {
                    if (array_key_exists($id, $parentOf)) {
                        $map['category'][$id] = ($map['category'][$id] ?? 0) + $n;
                    }
                }
            }
            $map['brand'] = Product::query()->listed()->original()->reorder()->whereNotNull('products.brand_id')
                ->selectRaw('products.brand_id AS b, COUNT(*) AS n')->groupBy('products.brand_id')->pluck('n', 'b')->map(fn ($n) => (int) $n)->all();

            $map['makes'] = VehicleMake::whereIn('id', array_keys($map['make']))->get(['id', 'name', 'slug'])->keyBy('id')->map->only('name', 'slug')->all();
            $modelIds = array_unique(array_map(fn ($k) => (int) explode('/', $k)[1], array_keys($map['model'])));
            $map['models'] = VehicleModel::whereIn('id', $modelIds)->get(['id', 'name', 'slug'])->keyBy('id')->map->only('name', 'slug')->all();
            $map['cats'] = Category::whereIn('id', array_keys($map['category']))->get(['id', 'name', 'slug', 'parent_id'])->keyBy('id')->map->only('name', 'slug', 'parent_id')->all();
            $map['brands'] = Brand::whereIn('id', array_keys($map['brand']))->get(['id', 'name', 'slug'])->keyBy('id')->map->only('name', 'slug')->all();

            return $map;
        });
    }

    // ---------------------------------------------------------------- every page (sitemap, admin list)

    /**
     * Every page that exists right now.
     *
     * @return Collection<int, array{path: string, type: string, label: string, count: int}>
     */
    public function all(): Collection
    {
        $m = $this->map();
        $out = [];
        $mk = fn ($id) => $m['makes'][$id] ?? null;
        $md = fn ($id) => $m['models'][$id] ?? null;
        $cat = fn ($id) => $m['cats'][$id] ?? null;
        $add = function (string $type, array $parts, string $label, int $n) use (&$out) {
            if (! in_array(null, $parts, true)) {
                $out[] = ['path' => '/parts/'.implode('/', $parts), 'type' => $type, 'label' => $label, 'count' => $n];
            }
        };

        foreach ($m['make'] as $a => $n) {
            $add('make', [$mk($a)['slug'] ?? null], ($mk($a)['name'] ?? '').' parts', $n);
        }
        foreach ($m['model'] as $k => $n) {
            [$a, $b] = explode('/', $k);
            $add('model', [$mk($a)['slug'] ?? null, $md($b)['slug'] ?? null], ($mk($a)['name'] ?? '').' '.($md($b)['name'] ?? '').' parts', $n);
        }
        foreach ($m['year'] as $k => $n) {
            [$a, $b, $y] = explode('/', $k);
            $add('year', [$mk($a)['slug'] ?? null, $md($b)['slug'] ?? null, $y], "$y ".($mk($a)['name'] ?? '').' '.($md($b)['name'] ?? '').' parts', $n);
        }
        foreach ($m['modelCat'] as $k => $n) {
            [$a, $b, $c] = explode('/', $k);
            $add('model_category', [$mk($a)['slug'] ?? null, $md($b)['slug'] ?? null, $cat($c)['slug'] ?? null], ($mk($a)['name'] ?? '').' '.($md($b)['name'] ?? '').' '.Landing::lowerName(Landing::partName($cat($c)['name'] ?? '')), $n);
        }
        foreach ($m['yearCat'] as $k => $n) {
            [$a, $b, $y, $c] = explode('/', $k);
            $add('year_category', [$mk($a)['slug'] ?? null, $md($b)['slug'] ?? null, $y, $cat($c)['slug'] ?? null], "$y ".($mk($a)['name'] ?? '').' '.($md($b)['name'] ?? '').' '.Landing::lowerName(Landing::partName($cat($c)['name'] ?? '')), $n);
        }
        foreach ($m['category'] as $c => $n) {
            $add('category', [$cat($c)['slug'] ?? null], $cat($c)['name'] ?? '', $n);
        }
        $pages = collect($out);
        foreach ($m['brand'] as $b => $n) {
            if ($brand = $m['brands'][$b] ?? null) {
                $pages->push(['path' => '/brands/'.$brand['slug'], 'type' => 'brand', 'label' => $brand['name'].' parts', 'count' => $n]);
            }
        }

        return $pages;
    }

    /** Pages good enough for Google (enough listings). */
    public function indexable(): Collection
    {
        return $this->all()->filter(fn ($p) => $p['count'] >= $this->minIndex())->values();
    }

    // ---------------------------------------------------------------- links to other pages

    /** @return list<array{title: string, links: list<array{label: string, url: string, count: int}>}> */
    public function links(Landing $l): array
    {
        $m = $this->map();
        $site = \App\Support\Seo\Seo::siteUrl();
        $mk = $l->make?->id;
        $md = $l->model?->id;
        $groups = [];
        $link = fn (string $label, array $parts, int $n) => ['label' => $label, 'url' => $site.'/parts/'.implode('/', $parts), 'count' => $n];
        $catLinks = function (array $counts, string $prefix, array $pathStart) use ($m, $link) {
            $out = [];
            foreach ($counts as $key => $n) {
                $c = (int) substr($key, strlen($prefix));
                if (($cat = $m['cats'][$c] ?? null) && str_starts_with($key, $prefix) && ! str_contains(substr($key, strlen($prefix)), '/')) {
                    $out[] = $link($cat['name'], [...$pathStart, $cat['slug']], $n);
                }
            }

            return collect($out)->sortByDesc('count')->take(40)->values()->all();
        };

        switch ($l->type) {
            case 'make':
                $models = [];
                foreach ($m['model'] as $k => $n) {
                    [$a, $b] = explode('/', $k);
                    if ((int) $a === $mk && ($model = $m['models'][$b] ?? null)) {
                        $models[] = $link($l->make->name.' '.$model['name'], [$l->make->slug, $model['slug']], $n);
                    }
                }
                $groups[] = ['title' => 'Pick your '.$l->make->name.' model', 'links' => collect($models)->sortBy('label')->values()->all()];
                break;

            case 'model':
                $years = [];
                foreach ($m['year'] as $k => $n) {
                    [$a, $b, $y] = explode('/', $k);
                    if ((int) $a === $mk && (int) $b === $md) {
                        $years[] = $link((string) $y, [$l->make->slug, $l->model->slug, $y], $n);
                    }
                }
                $groups[] = ['title' => 'Pick your year', 'links' => collect($years)->sortByDesc('label')->values()->all()];
                $groups[] = ['title' => 'Shop by part', 'links' => $catLinks($m['modelCat'], "$mk/$md/", [$l->make->slug, $l->model->slug])];
                break;

            case 'year':
                $groups[] = ['title' => 'Shop by part', 'links' => $catLinks($m['yearCat'], "$mk/$md/{$l->year}/", [$l->make->slug, $l->model->slug, $l->year])];
                $groups[] = ['title' => 'Other years', 'links' => $this->otherYears($l, null)];
                break;

            case 'model_category':
                $groups[] = ['title' => 'Pick your year', 'links' => $this->otherYears($l, $l->category->id, true)];
                break;

            case 'year_category':
                $groups[] = ['title' => 'Other parts for the '.$l->vehicle(), 'links' => collect($catLinks($m['yearCat'], "$mk/$md/{$l->year}/", [$l->make->slug, $l->model->slug, $l->year]))
                    ->reject(fn ($x) => $x['label'] === $l->category->name)->values()->all()];
                $groups[] = ['title' => ucfirst(Landing::lowerName(Landing::partName($l->category->name))).' for other years', 'links' => $this->otherYears($l, $l->category->id)];
                break;

            case 'category':
                $subs = [];
                foreach ($m['cats'] as $id => $c) {
                    if ((int) $c['parent_id'] === $l->category->id && ($n = $m['category'][$id] ?? 0)) {
                        $subs[] = ['label' => $c['name'], 'url' => $site.'/parts/'.$c['slug'], 'count' => $n];
                    }
                }
                $groups[] = ['title' => 'Types of '.Landing::lowerName(Landing::partName($l->category->name)), 'links' => collect($subs)->sortByDesc('count')->values()->all()];
                $vehicles = [];
                foreach ($m['modelCat'] as $k => $n) {
                    [$a, $b, $c] = explode('/', $k);
                    if ((int) $c === $l->category->id && ($make = $m['makes'][$a] ?? null) && ($model = $m['models'][$b] ?? null)) {
                        $vehicles[] = $link($make['name'].' '.$model['name'], [$make['slug'], $model['slug'], $l->category->slug], $n);
                    }
                }
                $groups[] = ['title' => 'Shop by vehicle', 'links' => collect($vehicles)->sortByDesc('count')->take(30)->values()->all()];
                break;
        }

        return array_values(array_filter($groups, fn ($g) => ! empty($g['links'])));
    }

    private function otherYears(Landing $l, ?int $categoryId, bool $includeSelf = false): array
    {
        $m = $this->map();
        $mk = $l->make->id;
        $md = $l->model->id;
        $out = [];
        foreach ($categoryId ? $m['yearCat'] : $m['year'] as $k => $n) {
            $p = explode('/', $k);
            if ((int) $p[0] !== $mk || (int) $p[1] !== $md || ($categoryId && (int) $p[3] !== $categoryId) || (! $includeSelf && (int) $p[2] === $l->year)) {
                continue;
            }
            $out[] = ['label' => $p[2], 'url' => \App\Support\Seo\Seo::siteUrl().'/parts/'.implode('/', array_filter([$l->make->slug, $l->model->slug, $p[2], $categoryId ? $l->category->slug : null])), 'count' => $n];
        }

        return collect($out)->sortByDesc('label')->values()->all();
    }

    // ---------------------------------------------------------------- words on the page

    /** Facts the automatic text is built from. */
    public function stats(Landing $l): array
    {
        return Cache::remember('seo.landing.stats.'.md5($l->path()).'.v'.Product::catalogVersion(), now()->addHours(6), function () use ($l) {
            $now = now()->toDateTimeString();
            $live = "CASE WHEN products.sale_price IS NOT NULL AND products.sale_price < products.price AND (products.sale_starts_at IS NULL OR products.sale_starts_at <= '$now') AND (products.deal_ends_at IS NULL OR products.deal_ends_at > '$now') THEN products.sale_price ELSE products.price END";
            $agg = $this->query($l)->reorder()->toBase()
                ->selectRaw("COUNT(*) AS n, MIN($live) AS lo, MAX($live) AS hi, COUNT(DISTINCT products.seller_id) AS sellers")->first();
            $topCats = $this->query($l)->reorder()->toBase()->selectRaw('products.category_id AS c, COUNT(*) AS n')
                ->groupBy('products.category_id')->orderByDesc('n')->limit(4)->pluck('c');

            $years = [];
            if ($l->model && ! $l->year) {
                $prefix = $l->make->id.'/'.$l->model->id.'/';
                foreach (array_keys($l->category ? $this->map()['yearCat'] : $this->map()['year']) as $k) {
                    $p = explode('/', $k);
                    if (str_starts_with($k, $prefix) && (! $l->category || (int) ($p[3] ?? 0) === $l->category->id)) {
                        $years[] = (int) $p[2];
                    }
                }
            }

            return [
                'count' => (int) $agg->n,
                'min' => $agg->lo !== null ? (float) $agg->lo : null,
                'max' => $agg->hi !== null ? (float) $agg->hi : null,
                'sellers' => (int) $agg->sellers,
                'categories' => Category::whereIn('id', $topCats)->pluck('name')->map(fn ($n) => Landing::lowerName($n))->values()->all(),
                'years' => $years ? [min($years), max($years)] : null,
            ];
        });
    }

    /** What the page says: the owner's own words where written, automatic text everywhere else. */
    public function content(Landing $l, ?array $stats = null): array
    {
        $auto = $this->auto($l, $stats ?? $this->stats($l));
        $own = SeoPage::where('path', $l->path())->first();

        return [
            'title' => $own?->title ?: $auto['title'],
            'description' => $own?->meta_description ?: $auto['description'],
            'heading' => $own?->heading ?: $auto['heading'],
            'intro' => $own?->intro ?: $auto['intro'],
            'custom' => (bool) $own,
            'auto' => $auto,
        ];
    }

    /** @return array{title: string, description: string, heading: string, intro: string} */
    public function auto(Landing $l, array $s): array
    {
        $n = $s['count'];
        $listings = number_format($n).' '.Str::plural('part', $n);
        $from = $s['min'] !== null ? ', from $'.number_format($s['min'], 2) : '';
        $cat = $l->category ? Landing::partName($l->category->name) : null;
        $catLower = $cat ? Landing::lowerName($cat) : null;

        $heading = match ($l->type) {
            'make', 'model', 'year' => $l->vehicle().' Parts & Accessories',
            'model_category', 'year_category' => $l->vehicle().' '.$cat,
            'category' => $cat,
            'brand' => $l->brand->name.' Parts & Accessories',
        };
        $title = match ($l->type) {
            'category' => $cat.' for Cars & Trucks',
            default => $heading,
        };

        $promise = match (true) {
            $l->isVehicle() => 'All marked to fit the '.$l->vehicle().', with the Panmotive Fit Guarantee.',
            default => 'Check what fits your vehicle, with the Panmotive Fit Guarantee.',
        };
        $what = match ($l->type) {
            'make', 'model', 'year' => "{$listings} for the {$l->vehicle()}",
            'model_category', 'year_category' => number_format($n)." {$catLower} for the {$l->vehicle()}",
            'category' => number_format($n)." {$catLower}",
            'brand' => number_format($n)." {$l->brand->name} ".Str::plural('part', $n),
        };
        $description = Str::limit("Shop {$what} from US sellers{$from}. {$promise}", 160, '…');

        $intro = [];
        $intro[] = match ($l->type) {
            'make', 'model', 'year' => "Looking for parts for your {$l->vehicle()}? Panmotive has {$listings} from ".$this->sellers($s['sellers']).($s['min'] !== null ? ', priced from $'.number_format($s['min'], 2).($s['max'] > $s['min'] ? ' to $'.number_format($s['max'], 2) : '') : '').'.',
            'model_category', 'year_category' => "Shopping for {$catLower} for your {$l->vehicle()}? Here are {$listings} from ".$this->sellers($s['sellers']).($s['min'] !== null ? ', priced from $'.number_format($s['min'], 2).($s['max'] > $s['min'] ? ' to $'.number_format($s['max'], 2) : '') : '').'.',
            'category' => "Browse {$listings} in {$catLower} from ".$this->sellers($s['sellers']).($s['min'] !== null ? ', priced from $'.number_format($s['min'], 2) : '').'.',
            'brand' => "Browse {$listings} by {$l->brand->name}, sold by ".$this->sellers($s['sellers']).' on Panmotive.',
        };
        if ($s['categories'] && ! $l->category) {
            $intro[] = 'Popular right now: '.$this->listWords($s['categories']).'.';
        }
        if ($s['years'] && $s['years'][0] !== $s['years'][1]) {
            $intro[] = "Parts here cover {$l->make->name} {$l->model->name} model years {$s['years'][0]}–{$s['years'][1]}; pick your year for an exact match.";
        }
        $intro[] = $l->isVehicle()
            ? "Every listing on this page is marked by its seller to fit the {$l->vehicle()}. If a part doesn't fit, the Panmotive Fit Guarantee has you covered."
            : 'Each listing shows the vehicles it fits. Add your vehicle at the top of the shop to see only parts for your car, and if a part doesn\'t fit, the Panmotive Fit Guarantee has you covered.';

        return ['title' => $title, 'description' => $description, 'heading' => $heading, 'intro' => implode(' ', $intro)];
    }

    private function sellers(int $n): string
    {
        return $n <= 1 ? 'an independent US seller' : $n.' independent US sellers';
    }

    private function listWords(array $words): string
    {
        return count($words) > 1 ? implode(', ', array_slice($words, 0, -1)).' and '.end($words) : ($words[0] ?? '');
    }
}
