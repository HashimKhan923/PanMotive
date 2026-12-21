<?php

namespace App\Services\Shopify;

use App\Models\Product;
use App\Models\ShopifyProductLink;
use Illuminate\Support\Str;

/**
 * Finds the listing a seller already has for a Shopify product (from a file upload or typed in), so
 * connecting Shopify takes that listing over instead of adding the same part a second time.
 * SKUs decide; the exact title is used to choose between them, or when there is no SKU match.
 */
class ShopifyListingMatcher
{
    /**
     * @param  list<string>  $skus  every SKU of the Shopify product
     * @param  list<int>  $taken  listings already matched to another Shopify product
     */
    public function find(int $sellerId, string $title, array $skus, array $taken = []): ?Product
    {
        $skus = array_values(array_unique(array_filter(array_map(fn ($s) => mb_strtolower(trim((string) $s)), $skus), 'strlen')));
        $open = fn () => Product::where('seller_id', $sellerId)
            ->whereNull('source_product_id') // a resold copy follows its supplier, not Shopify
            ->whereNotIn('id', $taken ?: [0])
            ->whereNotIn('id', ShopifyProductLink::select('product_id'))
            ->orderBy('id');

        $wanted = self::titleKey($title);
        if ($skus) {
            $best = $open()->with('variants:id,product_id,sku')
                ->where(fn ($q) => $q->whereIn('sku', $skus)->orWhereHas('variants', fn ($v) => $v->whereIn('sku', $skus)))
                ->get()
                ->sortByDesc(fn (Product $p) => [
                    self::titleKey($p->title) === $wanted ? 1 : 0,
                    count(array_intersect($skus, $p->variants->pluck('sku')->push($p->sku)->map(fn ($s) => mb_strtolower(trim((string) $s)))->unique()->all())),
                ])->first();
            if ($best) {
                return $best;
            }
        }

        return $wanted === '' ? null : $open()->where('title', Str::limit(trim($title), 190, ''))->first();
    }

    private static function titleKey(string $title): string
    {
        return mb_strtolower(Str::limit(trim($title), 190, ''));
    }
}
