<?php

namespace App\Support\Seo;

use App\Models\Product;
use App\Services\Shipping\ShippingEstimateService;
use Illuminate\Support\Str;

/**
 * The schema.org "Product" Google reads from a listing page. Built only from facts the seller
 * entered (never from free text a seller could stuff), so every listing is described the same way:
 * brand, part number, condition, price, stock, rating, shipping, returns and the vehicles it fits.
 * This is what earns the stars, price and "Free shipping" lines in Google results.
 */
class ProductSchema
{
    /** @return array<string, mixed> */
    public static function for(Product $product): array
    {
        $shipped = $product->shippedProduct();
        $seller = $product->seller?->sellerProfile;
        $url = route('products.show', $product->slug);
        $price = $product->effectivePrice();

        $images = $shipped->getMedia('images')->take(8)
            ->map(fn ($m) => $m->getUrl('webp') ?: $m->getUrl())->filter()->values()->all();

        $offer = array_filter([
            '@type' => 'Offer',
            'url' => $url,
            'priceCurrency' => 'USD',
            'price' => number_format($price, 2, '.', ''),
            'priceValidUntil' => $product->isOnDeal() && $product->deal_ends_at ? $product->deal_ends_at->toDateString() : null,
            'availability' => self::availability($product),
            'itemCondition' => self::condition($product->condition),
            'seller' => $seller ? ['@type' => 'Organization', 'name' => $seller->business_name] : null,
            'shippingDetails' => self::shipping($shipped),
            'hasMerchantReturnPolicy' => self::returns($seller),
        ], fn ($v) => $v !== null && $v !== []);

        $schema = array_filter([
            '@type' => 'Product',
            'name' => Str::limit(ListingSeo::cleanTitle((string) $product->title), 150, ''),
            'description' => Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $product->description))), 4900, '') ?: null,
            'url' => $url,
            'image' => $images ?: null,
            'sku' => $product->sku ?: null,
            'mpn' => $product->part_number ?: ($product->oem_number ?: null),
            'brand' => ($brand = ListingSeo::publicBrand($product)) ? ['@type' => 'Brand', 'name' => $brand] : null,
            'category' => $product->category?->name,
            'offers' => $offer,
            'aggregateRating' => (int) $product->reviews_count > 0 && (float) $product->avg_rating > 0 ? [
                '@type' => 'AggregateRating',
                'ratingValue' => round((float) $product->avg_rating, 1),
                'reviewCount' => (int) $product->reviews_count,
                'bestRating' => 5, 'worstRating' => 1,
            ] : null,
            'isAccessoryOrSparePartFor' => self::vehicles($product),
        ], fn ($v) => $v !== null && $v !== []);

        return $schema;
    }

    private static function availability(Product $product): string
    {
        $inStock = $product->hasVariants()
            ? $product->activeVariants->contains(fn ($v) => (int) $v->quantity > 0)
            : (int) $product->quantity > 0;

        return 'https://schema.org/'.($inStock ? 'InStock' : 'OutOfStock');
    }

    private static function condition(?string $condition): string
    {
        return 'https://schema.org/'.match (strtolower((string) $condition)) {
            'used', 'open_box' => 'UsedCondition',   // Google counts open-box items as used
            'refurbished', 'remanufactured' => 'RefurbishedCondition',
            default => 'NewCondition',
        };
    }

    /** Free or flat-rate shipping to the US, with handling + transit days. Weight-based rates are left out. */
    private static function shipping(Product $shipped): ?array
    {
        $policy = app(ShippingEstimateService::class)->policyForProduct($shipped);
        $method = $policy?->method();
        if (! in_array($method, ['free', 'flat'], true)) {
            return null;
        }
        $handling = max(0, $shipped->effectiveHandlingDays());

        return [
            '@type' => 'OfferShippingDetails',
            'shippingRate' => ['@type' => 'MonetaryAmount', 'value' => $method === 'free' ? '0' : number_format((float) $policy->flat_rate, 2, '.', ''), 'currency' => 'USD'],
            'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'US'],
            'deliveryTime' => [
                '@type' => 'ShippingDeliveryTime',
                'handlingTime' => ['@type' => 'QuantitativeValue', 'minValue' => 0, 'maxValue' => max(1, $handling), 'unitCode' => 'DAY'],
                'transitTime' => ['@type' => 'QuantitativeValue', 'minValue' => 2, 'maxValue' => 5, 'unitCode' => 'DAY'],
            ],
        ];
    }

    private static function returns($seller): array
    {
        $days = max((int) config('marketplace.returns.window_days', 30), (int) ($seller?->return_window_days ?? 30));

        return array_filter([
            '@type' => 'MerchantReturnPolicy',
            'applicableCountry' => 'US',
            'returnPolicyCategory' => $days > 0 ? 'https://schema.org/MerchantReturnFiniteReturnWindow' : 'https://schema.org/MerchantReturnNotPermitted',
            'merchantReturnDays' => $days > 0 ? $days : null,
            'returnMethod' => $days > 0 ? 'https://schema.org/ReturnByMail' : null,
            'returnFees' => $days > 0 ? ($seller?->return_shipping === 'seller' ? 'https://schema.org/FreeReturn' : 'https://schema.org/ReturnShippingFees') : null,
        ]);
    }

    /** Up to 25 make/model/year-range entries, so Google can match "fits 2018 Honda Civic" searches. */
    private static function vehicles(Product $product): ?array
    {
        $groups = $product->fitments->groupBy(fn ($v) => ($v->make?->name ?? '').'|'.($v->model?->name ?? ''));

        $out = $groups->map(function ($vehicles, $key) {
            [$make, $model] = explode('|', $key);
            if ($make === '') {
                return null;
            }
            $years = $vehicles->pluck('year')->filter()->unique()->sort()->values();

            return array_filter([
                '@type' => 'Car',
                'name' => trim(($years->isNotEmpty() ? ($years->first() === $years->last() ? $years->first() : $years->first().'–'.$years->last()).' ' : '').$make.' '.$model),
                'brand' => ['@type' => 'Brand', 'name' => $make],
                'model' => $model ?: null,
                'vehicleModelDate' => $years->count() === 1 ? (string) $years->first() : null,
            ]);
        })->filter()->take(25)->values()->all();

        return $out ?: null;
    }
}
