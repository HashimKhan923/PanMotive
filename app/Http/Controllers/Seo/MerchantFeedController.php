<?php

namespace App\Http\Controllers\Seo;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Seo\DuplicateGroups;
use App\Services\Shipping\ShippingEstimateService;
use App\Support\Seo\ListingSeo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The product feed for Google Merchant Center FREE listings (Shopping tab, Images, Search):
 * panmotive.com/feeds/google-shopping.xml. Different from the Offsite Ads feed on purpose: it lists
 * every listing that passes the Google quality gate (not only sellers in the paid ads program), only
 * the main listing when several sellers sell the same part, and its links carry no ad tracking, so
 * a sale from a free listing never costs the seller an ad fee.
 */
class MerchantFeedController extends Controller
{
    /** Google product taxonomy: Vehicles & Parts > Vehicle Parts & Accessories. */
    private const GOOGLE_CATEGORY = 5613;

    public function __invoke()
    {
        $xml = Cache::remember('feeds.google_shopping.v'.Product::catalogVersion(), now()->addHours(6), fn () => $this->build());

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8'])
            ->header('X-Robots-Tag', 'noindex');
    }

    private function build(): string
    {
        $x = fn ($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $money = fn ($v) => number_format((float) $v, 2, '.', '').' USD';
        $hidden = ListingSeo::hidden();                          // not complete yet → not offered to Google
        $copies = app(DuplicateGroups::class)->copies();         // same part from another seller → main listing only
        $shipping = app(ShippingEstimateService::class);

        $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel>'
            .'<title>'.$x(config('app.name')).'</title>'
            .'<link>'.$x(url('/')).'</link>'
            .'<description>'.$x(config('app.name').' auto parts from independent US sellers').'</description>';

        Product::listed()->original()->where('products.price', '>', 0)
            ->with(['brand', 'category.parent', 'seller.sellerProfile', 'media', 'fitments.make', 'fitments.model', 'shippingPolicy'])
            ->chunkById(200, function ($products) use (&$out, $x, $money, $hidden, $copies, $shipping) {
                foreach ($products as $p) {
                    if (isset($hidden[$p->id]) || isset($copies[$p->id]) || ! $p->hasMedia('images')) {
                        continue;
                    }
                    if ($p->quantity <= 0 && preg_match('/\bcoming soon\b/i', $p->title)) {
                        continue; // announced, not for sale yet: Google only wants what can be bought
                    }
                    $images = $p->getMedia('images');
                    $price = (float) $p->price;
                    $effective = $p->effectivePrice();
                    $inStock = $p->hasVariants() ? $p->activeVariants()->where('quantity', '>', 0)->exists() : $p->quantity > 0;
                    $type = $p->category ? trim(($p->category->parent ? $p->category->parent->name.' > ' : '').$p->category->name) : null;
                    $brand = ListingSeo::publicBrand($p);
                    $mpn = $p->part_number ?: $p->oem_number;
                    $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string) $p->description)), ENT_QUOTES | ENT_HTML5)));

                    $out .= '<item>'
                        .'<g:id>PM-'.$p->id.'</g:id>'
                        .'<g:title>'.$x(Str::limit(ListingSeo::title($p), 150, '')).'</g:title>'
                        .'<g:description>'.$x(Str::limit($text ?: $p->title, 4900)).'</g:description>'
                        .'<g:link>'.$x(route('products.show', $p->slug).'?'.http_build_query(['utm_source' => 'google', 'utm_medium' => 'free_listings'])).'</g:link>'
                        .'<g:image_link>'.$x(url($images->first()->getUrl())).'</g:image_link>';
                    foreach ($images->slice(1, 9) as $img) {
                        $out .= '<g:additional_image_link>'.$x(url($img->getUrl())).'</g:additional_image_link>';
                    }
                    $out .= '<g:availability>'.($inStock ? 'in_stock' : 'out_of_stock').'</g:availability>'
                        .'<g:price>'.$money($price).'</g:price>'
                        .($effective < $price ? '<g:sale_price>'.$money($effective).'</g:sale_price>' : '')
                        .'<g:condition>'.($p->condition === 'refurbished' ? 'refurbished' : (in_array($p->condition, ['used', 'open_box'], true) ? 'used' : 'new')).'</g:condition>'
                        .'<g:google_product_category>'.self::GOOGLE_CATEGORY.'</g:google_product_category>'
                        .($type ? '<g:product_type>'.$x($type).'</g:product_type>' : '')
                        .($brand ? '<g:brand>'.$x($brand).'</g:brand>' : '')
                        .($mpn ? '<g:mpn>'.$x(Str::limit($mpn, 70, '')).'</g:mpn>' : '')
                        .(! $brand || ! $mpn ? '<g:identifier_exists>no</g:identifier_exists>' : '');

                    // Exactly what checkout charges a guest for one of these (weight table, seller policy,
                    // free over the threshold), so Google never shows a different shipping price.
                    $out .= '<g:shipping><g:country>US</g:country><g:price>'.$money($shipping->singleItemRate($p)).'</g:price></g:shipping>'
                        .($p->weight_lbs > 0 ? '<g:shipping_weight>'.number_format((float) $p->weight_lbs, 2, '.', '').' lb</g:shipping_weight>' : '');
                    $handling = max(0, $p->effectiveHandlingDays());
                    $out .= '<g:min_handling_time>'.min($handling, 1).'</g:min_handling_time><g:max_handling_time>'.max(1, $handling).'</g:max_handling_time>'
                        // Google asks marketplaces to say which seller each part comes from (never changes, no personal data).
                        .'<g:external_seller_id>panmotive-seller-'.($p->seller?->sellerProfile?->id ?? 'u'.$p->seller_id).'</g:external_seller_id>'
                        .'<g:custom_label_0>'.$x($p->seller?->sellerProfile?->business_name).'</g:custom_label_0>'
                        .'</item>';
                }
            });

        return $out.'</channel></rss>';
    }
}
