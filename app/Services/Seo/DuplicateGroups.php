<?php

namespace App\Services\Seo;

use App\Models\Product;
use App\Support\Seo\ListingSeo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The same part listed by several sellers (same brand + same part or OEM number) is one product to
 * Google. Each group has one main listing — complete, in stock, cheapest, best photos — that every
 * other copy points Google at (canonical), so one strong page ranks instead of several weak ones.
 * Every listing still sells normally; buyers see the others in an "Other sellers" box.
 */
class DuplicateGroups
{
    private ?array $map = null;

    /** "Yf-AC18 ss" → "YFAC18SS"; too short or placeholder numbers don't group. */
    public static function normalise(?string $number): ?string
    {
        $n = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $number));

        return strlen($n) >= 4 && ! preg_match('/^(N\/?A|NONE|0+|UNKNOWN|TBD|NA)$/', $n) ? $n : null;
    }

    /**
     * @return array{byProduct: array<int, string>, groups: array<string, list<int>>}  groups list
     *         product ids best first (index 0 = the main listing)
     */
    public function map(): array
    {
        return $this->map ??= Cache::remember('seo.duplicates.v'.Product::catalogVersion(), now()->addHours(6), function () {
            $rows = Product::query()->listed()->original()->reorder()->whereNotNull('products.brand_id')
                ->where(fn ($q) => $q->whereNotNull('products.part_number')->orWhereNotNull('products.oem_number'))
                ->get(['products.id', 'products.brand_id', 'products.part_number', 'products.oem_number', 'products.seller_id']);

            $keys = [];
            foreach ($rows as $p) {
                if ($n = self::normalise($p->part_number) ?? self::normalise($p->oem_number)) {
                    $keys['b'.$p->brand_id.':'.$n][] = $p->id;
                }
            }
            // A group needs two different sellers; one store listing the same part twice is its own business.
            $sellerOf = $rows->pluck('seller_id', 'id');
            $keys = array_filter($keys, fn ($ids) => count(array_unique(array_map(fn ($id) => $sellerOf[$id], $ids))) > 1);
            if (! $keys) {
                return ['byProduct' => [], 'groups' => []];
            }

            $hidden = ListingSeo::hidden();
            $members = Product::with(['seller.sellerProfile'])->withCount(['media as photos_count' => fn ($q) => $q->where('collection_name', 'images')])
                ->whereIn('id', array_merge(...array_values($keys)))->get()->keyBy('id');

            $groups = $byProduct = [];
            foreach ($keys as $key => $ids) {
                $ranked = collect($ids)->map(fn ($id) => $members[$id] ?? null)->filter()
                    ->sortBy(fn (Product $p) => [
                        isset($hidden[$p->id]) ? 1 : 0,          // complete listings first
                        $p->quantity > 0 ? 0 : 1,                 // in stock
                        round($p->effectivePrice(), 2),           // cheapest
                        -min(10, (int) $p->photos_count),         // more photos
                        -(float) ($p->seller?->sellerProfile?->rating ?? 0),
                        $p->id,
                    ])->pluck('id')->values()->all();
                $groups[$key] = $ranked;
                foreach ($ranked as $id) {
                    $byProduct[$id] = $key;
                }
            }

            return ['byProduct' => $byProduct, 'groups' => $groups];
        });
    }

    /** The main listing of this product's group, or null when it has no copies. */
    public function mainFor(Product $p): ?int
    {
        $key = $this->map()['byProduct'][$p->id] ?? null;

        return $key ? $this->map()['groups'][$key][0] : null;
    }

    /** Listings of the same part by other sellers, best first. */
    public function othersFor(Product $p): Collection
    {
        $key = $this->map()['byProduct'][$p->id] ?? null;
        if (! $key) {
            return collect();
        }
        $ids = array_values(array_diff($this->map()['groups'][$key], [$p->id]));

        return Product::listed()->whereIn('products.id', $ids)->with(['seller.sellerProfile', 'shippingPolicy'])->get()
            ->sortBy(fn ($o) => array_search($o->id, $ids, true))->values();
    }

    /** Ids of listings that are copies (not the main one): kept out of the sitemap. */
    public function copies(): array
    {
        $out = [];
        foreach ($this->map()['groups'] as $ids) {
            foreach (array_slice($ids, 1) as $id) {
                $out[$id] = true;
            }
        }

        return $out;
    }

    /** @return array{groups: int, listings: int} */
    public function summary(): array
    {
        $g = $this->map()['groups'];

        return ['groups' => count($g), 'listings' => array_sum(array_map('count', $g))];
    }
}
