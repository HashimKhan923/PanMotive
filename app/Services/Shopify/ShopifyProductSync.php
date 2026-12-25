<?php

namespace App\Services\Shopify;

use App\Jobs\FetchProductImages;
use App\Models\Brand;
use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ShopifyConnection;
use App\Models\ShopifyProductLink;
use App\Services\Seller\CategoryResolver;
use App\Services\Seller\Import\FitmentMatcher;
use App\Services\Seller\ProductCsvImporter;
use App\Support\Html\DescriptionSanitizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Keeps one Panmotive product in step with one Shopify product.
 *
 * Shopify is the source of truth for: title, description, brand (vendor), SKU, prices, stock,
 * weight (unless the seller keeps their own weights here), options/variants, photos and live/draft status. Panmotive keeps what sellers set here and
 * Shopify doesn't know about: category (detected once), vehicle fitment (added to, never removed),
 * shipping policy, offers, etc.
 */
class ShopifyProductSync
{
    public const PRODUCT_FIELDS = <<<'GQL'
        fragment P on Product {
          id title descriptionHtml vendor productType status tags isGiftCard
          media(first: 50) { nodes { ... on MediaImage { id image { url } } } }
          variants(first: 50) { pageInfo { hasNextPage endCursor } nodes { ...V } }
        }
        GQL."\n".self::VARIANT_FIELDS;

    public const VARIANT_FIELDS = <<<'GQL'
        fragment V on ProductVariant {
            id title sku price compareAtPrice inventoryQuantity inventoryPolicy position
            selectedOptions { name value }
            image { url }
            inventoryItem { tracked requiresShipping measurement { weight { unit value } } }
        }
        GQL;

    /** Stock shown for a variant Shopify doesn't count, or keeps selling when sold out (same as file uploads). */
    public const UNTRACKED_STOCK = ProductCsvImporter::UNTRACKED_STOCK;

    public function __construct(
        private CategoryResolver $categories,
        private FitmentMatcher $fitment,
        private DescriptionSanitizer $sanitizer,
        private ShopifyListingMatcher $matcher,
        private ShopifyStockPusher $pusher,
    ) {}

    public static function numericId(string|int|null $gid): ?int
    {
        return $gid !== null && preg_match('/(\d+)$/', (string) $gid, $m) ? (int) $m[1] : null;
    }

    /** Fetch the product's current state from Shopify and apply it (a missing product is a delete). */
    public function syncById(ShopifyConnection $c, int $shopifyProductId): string
    {
        // Not while a stock change for it is on its way to Shopify, or we'd copy back the old number.
        return ShopifyStockPusher::lock($c->id, $shopifyProductId)->block(60, fn () => $this->readAndApply($c, $shopifyProductId));
    }

    private function readAndApply(ShopifyConnection $c, int $shopifyProductId): string
    {
        $client = ShopifyClient::for($c);
        $id = "gid://shopify/Product/{$shopifyProductId}";
        $product = $client->query('query($id: ID!) { product(id: $id) { ...P } } '.self::PRODUCT_FIELDS, ['id' => $id])['product'] ?? null;
        if (! $product) {
            return $this->remove($c, $shopifyProductId);
        }

        // A product can have up to 2,048 options: read the rest page by page, or they'd look removed.
        $page = $product['variants']['pageInfo'] ?? [];
        while ($page['hasNextPage'] ?? false) {
            $more = $client->query('query($id: ID!, $after: String) { product(id: $id) { variants(first: 50, after: $after) { pageInfo { hasNextPage endCursor } nodes { ...V } } } } '
                .self::VARIANT_FIELDS, ['id' => $id, 'after' => $page['endCursor']])['product']['variants'] ?? null;
            if (! $more) {
                throw new \RuntimeException('Shopify stopped answering while reading the options.');
            }
            array_push($product['variants']['nodes'], ...$more['nodes']);
            $page = $more['pageInfo'];
        }
        unset($product['variants']['pageInfo']);

        return $this->apply($c, $product);
    }

    /** Stock changed on an inventory item → find its product and sync that. */
    public function syncByInventoryItem(ShopifyConnection $c, int $inventoryItemId): string
    {
        $data = ShopifyClient::for($c)->query('query($id: ID!) { inventoryItem(id: $id) { variant { product { id } } } }', [
            'id' => "gid://shopify/InventoryItem/{$inventoryItemId}",
        ]);
        $productId = self::numericId($data['inventoryItem']['variant']['product']['id'] ?? null);

        return $productId ? $this->syncById($c, $productId) : 'skipped';
    }

    /**
     * @param  array<string,mixed>  $sp  a Product node from the GraphQL API
     * @return string created|updated|unchanged|skipped
     */
    public function apply(ShopifyConnection $c, array $sp): string
    {
        $shopifyId = self::numericId($sp['id']);
        $hash = sha1(json_encode($sp));
        $link = ShopifyProductLink::where('shopify_connection_id', $c->id)->where('shopify_product_id', $shopifyId)->first();
        $product = $link?->product;

        if ($product && $link->payload_hash === $hash && ! $product->trashed()) {
            return 'unchanged'; // Shopify often sends several identical updates for one save
        }

        return DB::transaction(function () use ($c, $sp, $shopifyId, $hash, $link, $product) {
            if ($product) {
                // An order placed here right now waits for us (or we for it), so its units aren't lost.
                Product::withTrashed()->whereKey($product->id)->lockForUpdate()->value('id');
                $product->refresh();
            }
            $adopted = false;
            if (! $link) {
                // One at a time per store, so two updates at once can't both create the listing.
                ShopifyConnection::whereKey($c->id)->lockForUpdate()->first();
                $link = ShopifyProductLink::where('shopify_connection_id', $c->id)->where('shopify_product_id', $shopifyId)->first();
                $product = $link?->product;
            }
            if (! $link) {
                $nodes = $sp['variants']['nodes'] ?? [];
                if (ProductCsvImporter::isAddOn((string) $sp['title'], (bool) ($sp['isGiftCard'] ?? false), (bool) ($nodes[0]['inventoryItem']['requiresShipping'] ?? true))) {
                    return 'skipped'; // shipping protection, gift cards, warranties: not parts
                }
                // Already listed here from a file upload? Take that listing over instead of adding it twice.
                $product = $this->matcher->find($c->seller_id, (string) $sp['title'], array_column($nodes, 'sku'));
                $adopted = (bool) $product;
            }

            $variants = collect($sp['variants']['nodes'] ?? [])->sortBy('position')->values();
            $hasOptions = $variants->count() > 1
                || ($variants->count() === 1 && ! $this->isDefaultVariant($variants[0]));
            // Units sold here that Shopify hasn't taken off yet stay sold.
            if ($product && ($unsent = $this->pusher->unsent($product->id))) {
                $variants = $variants->map(function ($v) use ($unsent, $hasOptions) {
                    $v['inventoryQuantity'] = (int) ($v['inventoryQuantity'] ?? 0) + ($unsent[$hasOptions ? (string) self::numericId($v['id']) : ''] ?? 0);

                    return $v;
                });
            }
            $first = $variants->first() ?? [];

            // Product price = the cheapest option; a higher "compare at" price means it's on sale.
            $cheapest = $variants->sortBy(fn ($v) => (float) $v['price'])->first() ?? [];
            [$price, $sale] = $this->prices($cheapest);
            $title = Str::limit(trim((string) $sp['title']) ?: 'Untitled product', 190, '');
            $isNew = ! $product || $product->trashed();
            // "Keep my own weights": a new product starts with Shopify's weight, after that the seller's stays.
            $keepWeights = $c->keep_own_weights && ! $isNew;

            $fields = [
                'title' => $title,
                'description' => $this->sanitizer->sanitize($sp['descriptionHtml'] ?? null, 20000),
                'brand_id' => $this->brandId($sp['vendor'] ?? null),
                'sku' => $hasOptions ? ($first['sku'] ?? null ?: null) : (($first['sku'] ?? '') ?: null),
                'price' => $price,
                'sale_price' => $sale,
                'quantity' => $variants->sum(fn ($v) => $this->stock($v)),
                'weight_lbs' => $this->weightLbs($first['inventoryItem']['measurement']['weight'] ?? null),
            ];

            if ($keepWeights) {
                unset($fields['weight_lbs']);
            }

            if ($isNew) {
                $product = Product::create($fields + [
                    'seller_id' => $c->seller_id,
                    'slug' => Str::slug(Str::limit($title, 120, '')).'-'.Str::random(6),
                    'category_id' => $this->categoryFor($sp, $title),
                    'condition' => Product::mentionsOpenBox($title) ? 'open_box' : 'new',
                    'status' => 'draft',
                ]);
                $result = 'created';
            } else {
                $titleChanged = $product->title !== $title;
                $product->update($fields);
                $result = 'updated';
            }

            // A part without a price must never go live.
            $free = $variants->isEmpty() || $variants->min(fn ($v) => (float) $v['price']) <= 0;
            $this->applyStatus($product, $free && ($sp['status'] ?? '') === 'ACTIVE' ? 'DRAFT' : (string) ($sp['status'] ?? 'DRAFT'));
            if ($isNew || ($titleChanged ?? false)) {
                $this->addFitment($product, $title, (array) ($sp['tags'] ?? []));
            }
            if ($adopted) {
                $this->adoptVariants($product, $hasOptions ? $variants->all() : []);
            }
            $this->syncVariants($product, $hasOptions ? $variants->all() : [], $keepWeights);
            $this->syncPhotos($product, $sp, $hasOptions ? $variants->all() : []);

            ShopifyProductLink::updateOrCreate(
                ['shopify_connection_id' => $c->id, 'shopify_product_id' => $shopifyId],
                ['product_id' => $product->id, 'payload_hash' => $hash, 'synced_at' => now()],
            );

            return $result;
        });
    }

    /** Deleted in Shopify → deleted here (photos go too). A listing with orders is archived instead. */
    public function remove(ShopifyConnection $c, int $shopifyProductId): string
    {
        $link = ShopifyProductLink::where('shopify_connection_id', $c->id)->where('shopify_product_id', $shopifyProductId)->first();
        $product = $link?->product;
        if (! $product) {
            $link?->delete();

            return 'skipped';
        }

        if (OrderItem::where('product_id', $product->id)->exists()) {
            $product->update(['status' => 'archived']);
            $link->delete();

            return 'archived';
        }

        $link->delete();
        if (! $product->trashed()) {
            $product->delete(); // queues removal of its photos from storage
        }

        return 'deleted';
    }

    /* ------------------------------------------------------------------ */

    private function isDefaultVariant(array $v): bool
    {
        $opts = $v['selectedOptions'] ?? [];

        return $opts === [] || (count($opts) === 1 && strcasecmp((string) $opts[0]['value'], 'Default Title') === 0);
    }

    /** @return array{0: float, 1: ?float} [price, sale price] */
    private function prices(array $v): array
    {
        $price = round((float) ($v['price'] ?? 0), 2);
        $compare = round((float) ($v['compareAtPrice'] ?? 0), 2);
        if ($compare > $price && $price > 0) {
            return [$compare, $price];
        }

        return [max($price, 0.01), null];
    }

    private function stock(array $v): int
    {
        $qty = max(0, min((int) ($v['inventoryQuantity'] ?? 0), 1_000_000));
        $notCounted = ! ($v['inventoryItem']['tracked'] ?? true) || ($v['inventoryPolicy'] ?? 'DENY') === 'CONTINUE';

        return $qty <= 0 && $notCounted ? self::UNTRACKED_STOCK : $qty;
    }

    private function weightLbs(?array $w): ?float
    {
        $value = (float) ($w['value'] ?? 0);
        if ($value <= 0) {
            return null;
        }

        return round($value * match (strtoupper((string) ($w['unit'] ?? 'POUNDS'))) {
            'GRAMS' => 0.00220462,
            'KILOGRAMS' => 2.20462,
            'OUNCES' => 0.0625,
            default => 1.0,
        }, 2) ?: null;
    }

    private function brandId(?string $vendor): ?int
    {
        $name = trim((string) $vendor);
        if ($name === '' || Str::length($name) > 80) {
            return null;
        }

        return Brand::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name])->id;
    }

    /** Product type and tags first, then the title (AI only when nothing else matches), else Other Parts. */
    private function categoryFor(array $sp, string $title): int
    {
        $hints = array_values(array_filter([(string) ($sp['productType'] ?? ''), ...array_map('strval', (array) ($sp['tags'] ?? []))], 'strlen'));
        if ($id = $this->categories->resolve(...$hints, ...[$title])) {
            return $id;
        }
        $ai = $this->categories->resolveMany([$title], true);
        if ($id = $ai[Str::lower(trim($title))] ?? null) {
            return $id;
        }

        return (int) (Category::where('slug', 'other-parts')->value('id') ?? Category::whereNull('parent_id')->orderBy('id')->value('id'));
    }

    private function addFitment(Product $product, string $title, array $tags): void
    {
        $ids = $this->fitment->fromText($title);
        foreach ($tags as $tag) {
            array_push($ids, ...$this->fitment->fromText((string) $tag));
        }
        if ($ids) {
            $product->fitments()->syncWithoutDetaching(array_values(array_unique($ids)));
        }
    }

    /** Shopify Active → live (or review, if the platform requires it); Draft/Archived/other → hidden. */
    private function applyStatus(Product $product, string $shopifyStatus): void
    {
        if ($shopifyStatus === 'ACTIVE') {
            if (in_array($product->status, ['active', 'pending_review'], true)) {
                return;
            }
            $needsReview = config('marketplace.listings.review_required') && ! $product->published_at;
            $product->forceFill([
                'status' => $needsReview ? 'pending_review' : 'active', // a staff take-down still goes to review (model hook)
                'published_at' => $product->published_at ?? ($needsReview ? null : now()),
            ])->save();

            return;
        }

        $target = $shopifyStatus === 'ARCHIVED' ? 'archived' : 'draft';
        if ($product->status !== $target) {
            $product->forceFill(['status' => $target])->save();
        }
    }

    /**
     * A listing taken over from a file upload: tie its options to Shopify's (same SKU, else same choice),
     * so carts, orders and stock history stay with them. Options Shopify doesn't have are switched off.
     */
    private function adoptVariants(Product $product, array $variants): void
    {
        $mine = $product->variants()->whereNull('shopify_variant_id')->orderBy('sort_order')->get();
        $norm = fn ($s) => mb_strtolower(trim((string) $s));
        $claim = function (callable $same) use (&$mine, &$variants) {
            foreach ($variants as $i => $v) {
                if ($hit = $mine->first(fn ($pv) => $same($pv, $v))) {
                    $hit->forceFill(['shopify_variant_id' => self::numericId($v['id'])])->saveQuietly();
                    $mine = $mine->reject(fn ($pv) => $pv->id === $hit->id);
                    unset($variants[$i]);
                }
            }
        };
        $values = fn (array $opts) => collect($opts)->map($norm)->sort()->values()->all();
        $claim(fn ($pv, $v) => $norm($pv->sku) !== '' && $norm($pv->sku) === $norm($v['sku'] ?? ''));
        $claim(fn ($pv, $v) => $values((array) $pv->options) === $values(array_column($v['selectedOptions'] ?? [], 'value')));

        $mine->each(fn ($pv) => $pv->update(['is_active' => false]));
    }

    /** One Panmotive option per Shopify variant, matched by Shopify's variant id. */
    private function syncVariants(Product $product, array $variants, bool $keepWeights = false): void
    {
        $keep = [];
        foreach (array_values($variants) as $i => $v) {
            $opts = collect($v['selectedOptions'] ?? [])->mapWithKeys(fn ($o) => [(string) $o['name'] => (string) $o['value']]);
            $label = Str::limit($opts->map(fn ($val, $name) => strcasecmp($name, 'Title') === 0 ? $val : "{$name}: {$val}")->implode(' / ') ?: (string) $v['title'], 120, '');
            [$price, $sale] = $this->prices($v);
            $sid = self::numericId($v['id']);
            $keep[] = $sid;
            $attrs = [
                'label' => $label,
                'options' => $opts->all(),
                'sku' => ($v['sku'] ?? '') ?: null,
                'price' => $price,
                'sale_price' => $sale,
                'quantity' => $this->stock($v),
                'weight_lbs' => $this->weightLbs($v['inventoryItem']['measurement']['weight'] ?? null),
                'is_active' => true,
                'sort_order' => $i,
            ];
            if ($keepWeights && $product->variants()->where('shopify_variant_id', $sid)->exists()) {
                unset($attrs['weight_lbs']);
            }
            $product->variants()->updateOrCreate(['shopify_variant_id' => $sid], $attrs);
        }

        // Options removed in Shopify (and, when it no longer has options, every Shopify option).
        $product->variants()->whereNotNull('shopify_variant_id')->whereNotIn('shopify_variant_id', $keep ?: [0])->get()->each->delete();
        $product->syncStockFromVariants();
    }

    /**
     * Photos follow Shopify: new ones are downloaded (photos queue), removed ones are deleted from
     * storage, and the order matches. Photos the seller added on Panmotive itself are left alone.
     */
    private function syncPhotos(Product $product, array $sp, array $variants): void
    {
        $wanted = [];
        foreach ($sp['media']['nodes'] ?? [] as $m) {
            if ($url = $m['image']['url'] ?? null) {
                $wanted[self::photoKey($url)] = $url;
            }
        }
        $variantPhotos = [];
        foreach ($variants as $v) {
            if ($url = $v['image']['url'] ?? null) {
                $wanted[self::photoKey($url)] ??= $url;
                $variantPhotos[self::numericId($v['id'])] = self::photoKey($url);
            }
        }

        $have = $product->getMedia('images')->filter(fn (Media $m) => filled($m->getCustomProperty('source_url')))
            ->keyBy(fn (Media $m) => self::photoKey((string) $m->getCustomProperty('source_url')));

        foreach ($have as $key => $media) {
            if (! isset($wanted[$key])) {
                $media->delete(); // removed in Shopify
            }
        }

        $missing = array_values(array_diff_key($wanted, $have->all()));
        if ($missing) {
            // Variant photo links are set by the photo job once each photo is in.
            $labels = [];
            foreach ($product->variants()->whereNotNull('shopify_variant_id')->get() as $pv) {
                if (($key = $variantPhotos[$pv->shopify_variant_id] ?? null) && in_array($wanted[$key], $missing, true)) {
                    $labels[$pv->label] = $wanted[$key];
                }
            }
            // The photo job takes 10 at a time: the rest follow in order, so the main photo stays first.
            $jobs = array_map(fn ($urls) => new FetchProductImages($product->id, $urls, array_intersect($labels, $urls)), array_chunk($missing, 10));
            $first = array_shift($jobs);
            dispatch($first->chain($jobs))->afterCommit();
        }

        // Photos already here: keep Shopify's order and the variant links.
        $order = array_flip(array_keys($wanted));
        foreach ($have as $key => $media) {
            if (isset($order[$key]) && $media->order_column !== $order[$key] + 1) {
                Media::whereKey($media->id)->update(['order_column' => $order[$key] + 1]);
            }
        }
        foreach ($product->variants()->whereNotNull('shopify_variant_id')->get() as $pv) {
            $key = $variantPhotos[$pv->shopify_variant_id] ?? null;
            $mediaId = $key ? $have->get($key)?->id : null;
            if ($mediaId && $pv->media_id !== $mediaId) {
                $pv->update(['media_id' => $mediaId]);
            }
        }
    }

    /** Shopify photo links carry "?v=…" — the file path alone identifies the photo. */
    public static function photoKey(string $url): string
    {
        return strtolower(strtok($url, '?'));
    }
}
