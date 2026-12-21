<?php

namespace App\Services\Shopify;

use App\Enums\OrderStatus;
use App\Jobs\PushShopifyStock;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ShopifyConnection;
use App\Models\ShopifyProductLink;
use App\Models\ShopifyStockPush;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Panmotive → Shopify stock. A paid order here takes the same units out of the seller's Shopify
 * store; a cancelled or returned one puts them back. Only changes made by our orders are sent
 * (as "+1 / −1", never as a total), so a sale in Shopify at the same moment is never overwritten.
 */
class ShopifyStockPusher
{
    /** After this long without success we stop trying and tell the seller. */
    private const GIVE_UP_DAYS = 3;

    private const LEVELS = 'id tracked inventoryLevels(first: 50) { nodes { isActive location { id } quantities(names: ["available"]) { quantity } } }';

    /** Reading a product from Shopify and changing its stock there must not overlap. */
    public static function lock(int $connectionId, int $shopifyProductId): Lock
    {
        return Cache::lock("shopify-product:{$connectionId}:{$shopifyProductId}", 130);
    }

    /**
     * Stripe is still in test mode: anyone can "pay" with a test card, and that must never lower a real
     * store's stock. Only the site owner's own orders go through, so they can try it out.
     */
    public static function testPayments(): bool
    {
        return str_starts_with((string) config('services.stripe.secret'), 'sk_test');
    }

    /* ---------------------------- recording ---------------------------- */

    /** Units were reserved for an order line. Shopify hears about it once the order is paid. */
    public function reserved(OrderItem $item): void
    {
        $link = $this->linkFor($item->product_id);
        if (! $link || (self::testPayments() && ! $item->order?->buyer?->hasRole('super_admin'))) {
            return;
        }
        $variantId = $item->product_variant_id
            ? \App\Models\ProductVariant::whereKey($item->product_variant_id)->value('shopify_variant_id')
            : null;
        if ($item->product_variant_id && ! $variantId) {
            return; // an option that only exists on Panmotive
        }

        ShopifyStockPush::create([
            'shopify_connection_id' => $link->shopify_connection_id,
            'order_item_id' => $item->id,
            'product_id' => $item->product_id,
            'shopify_product_id' => $link->shopify_product_id,
            'shopify_variant_id' => $variantId,
            'delta' => -(int) $item->quantity,
            'reference' => $item->order?->order_number,
            'status' => 'held',
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    /** The order is paid: send its stock changes. Safe to call twice. */
    public function paid(Order $order): void
    {
        $this->release(ShopifyStockPush::where('status', 'held')->whereIn('order_item_id', $order->items()->pluck('id')));
    }

    /** The line was cancelled or came back into stock: undo exactly what its sale did in Shopify. */
    public function putBack(OrderItem $item): void
    {
        $sale = ShopifyStockPush::where('order_item_id', $item->id)->whereNull('reverses_id')->latest('id')->first();
        if (! $sale) {
            return; // Shopify was never told about this sale, so there's nothing to undo
        }
        if (ShopifyStockPush::whereKey($sale->id)->where('status', 'held')->update(['status' => 'cancelled'])) {
            return;
        }
        if (! in_array($sale->status, ['pending', 'sent'], true)) {
            return;
        }
        $row = ShopifyStockPush::firstOrCreate(['reverses_id' => $sale->id], [
            ...$sale->only(['shopify_connection_id', 'order_item_id', 'product_id', 'shopify_product_id', 'shopify_variant_id', 'reference']),
            'delta' => -$sale->delta,
            'status' => 'pending',
            'idempotency_key' => (string) Str::uuid(),
        ]);
        if ($row->wasRecentlyCreated) {
            $this->queue($sale->shopify_connection_id);
        }
    }

    /** Keeps checkout and a sync of the same product from writing its stock at the same moment. */
    public function lockProduct(?int $productId): void
    {
        if ($productId && $this->linkFor($productId)) {
            Product::whereKey($productId)->lockForUpdate()->value('id');
        }
    }

    /**
     * Units our orders took (or gave back) that Shopify's own count doesn't include yet.
     *
     * @return array<int|string, int> Shopify variant id ('' for a product without options) => units
     */
    public function unsent(int $productId): array
    {
        return ShopifyStockPush::where('product_id', $productId)->whereIn('status', ShopifyStockPush::UNSENT)->get()
            ->groupBy(fn ($p) => (string) $p->shopify_variant_id)->map(fn ($g) => (int) $g->sum('delta'))->all();
    }

    private function linkFor(?int $productId): ?ShopifyProductLink
    {
        if (! $productId) {
            return null;
        }
        $link = ShopifyProductLink::with('connection')->where('product_id', $productId)->latest('id')->first();
        $c = $link?->connection;

        return $c && $c->approved_at && $c->status !== 'disconnected' && $c->canWriteStock() ? $link : null;
    }

    private function release($held): void
    {
        $connections = (clone $held)->distinct()->pluck('shopify_connection_id');
        if ($connections->isNotEmpty() && $held->update(['status' => 'pending'])) {
            $connections->each(fn ($id) => $this->queue($id));
        }
    }

    /** Only once the order is saved: a job that starts sooner would find nothing to send. */
    private function queue(int $connectionId): void
    {
        DB::afterCommit(fn () => PushShopifyStock::dispatch($connectionId));
    }

    /* ----------------------------- sending ----------------------------- */

    /** Safety net: anything a missed job or an outage left behind. @return int stores with changes to send */
    public function sweep(): int
    {
        $held = fn () => ShopifyStockPush::where('status', 'held');
        $this->release($held()->whereHas('orderItem.order', fn ($q) => $q->whereNotIn('status', [OrderStatus::Placed->value, OrderStatus::Cancelled->value])));
        $held()->whereNull('order_item_id')->update(['status' => 'cancelled']);

        $ids = ShopifyStockPush::where('status', 'pending')->distinct()->pluck('shopify_connection_id');
        $ids->each(fn ($id) => PushShopifyStock::dispatch($id));

        return $ids->count();
    }

    /** Send everything this store is owed, oldest first. @return int changes that still have to be retried */
    public function push(ShopifyConnection $c): int
    {
        $retry = 0;
        $client = ShopifyClient::for($c);
        foreach (ShopifyStockPush::where('shopify_connection_id', $c->id)->where('status', 'pending')->orderBy('id')->pluck('id') as $id) {
            $row = ShopifyStockPush::find($id);
            if (! $row) {
                continue;
            }
            try {
                $sent = self::lock($c->id, $row->shopify_product_id)->block(60, fn () => $this->send($client, $c, $row->refresh()));
                $retry += $sent ? 0 : 1;
            } catch (ShopifyAuthException $e) {
                throw $e; // nothing more can be sent until the seller reconnects; the rows wait
            } catch (\Throwable $e) {
                $this->tryLater($c, $row, $e->getMessage());
                $retry++;
            }
        }

        return $retry;
    }

    /** @return bool finished (sent, or nothing to send); false = try again later */
    private function send(ShopifyClient $client, ShopifyConnection $c, ShopifyStockPush $row): bool
    {
        if ($row->status !== 'pending') {
            return true; // another worker got here first
        }

        // Decided once and saved before sending: a retry must repeat exactly the same change.
        if (! $row->changes) {
            if ($row->reverses_id) {
                $sale = $row->sale;
                if ($sale?->status === 'pending') {
                    return false; // its sale goes first
                }
                if ($sale?->status !== 'sent') {
                    return $this->finish($row, 'skipped', 'Shopify never took this sale out of stock.');
                }
                $changes = array_map(fn ($ch) => ['delta' => -$ch['delta']] + $ch, $sale->changes ?? []);
            } else {
                $item = $this->inventoryItem($client, $row);
                if (! $item || ! ($item['tracked'] ?? true)) {
                    return $this->finish($row, 'skipped', $item ? 'Shopify does not count stock for this item.' : 'No longer in Shopify.');
                }
                $changes = $this->spread($item, $row->delta);
                if (! $changes) {
                    return $this->giveUp($c, $row, 'it is not stocked at any Shopify location');
                }
            }
            $row->update(['changes' => $changes]);
        }

        $data = $client->query(<<<'GQL'
            mutation($input: InventoryAdjustQuantitiesInput!, $key: String!) {
              inventoryAdjustQuantities(input: $input) @idempotent(key: $key) {
                inventoryAdjustmentGroup { id }
                userErrors { code message }
              }
            }
            GQL, [
            'input' => [
                'name' => 'available',
                'reason' => $row->delta < 0 ? 'other' : 'restock',
                'referenceDocumentUri' => 'gid://panmotive/Order/'.rawurlencode($row->reference ?: (string) $row->id),
                'changes' => array_map(fn ($ch) => $ch + ['changeFromQuantity' => null], $row->changes),
            ],
            'key' => $row->idempotency_key,
        ])['inventoryAdjustQuantities'] ?? null;
        if (! $data) {
            throw new \RuntimeException('Shopify gave no answer to a stock change.');
        }

        $error = $data['userErrors'][0] ?? null;
        if (! $error) {
            return $this->finish($row, 'sent');
        }
        switch ($error['code'] ?? '') {
            case 'IDEMPOTENCY_PREVIOUS_ATTEMPT_FAILED':
            case 'ADJUST_QUANTITIES_FAILED':
            case 'INVALID_LOCATION':
                // Nothing was changed: start this one over.
                $row->update(['idempotency_key' => (string) Str::uuid(), 'changes' => null]);
                // no break
            case 'IDEMPOTENCY_CONCURRENT_REQUEST':
            case 'SERVICE_UNAVAILABLE':
                return $this->tryLater($c, $row, (string) $error['message']);
            default:
                return $this->giveUp($c, $row, (string) $error['message']);
        }
    }

    private function inventoryItem(ShopifyClient $client, ShopifyStockPush $row): ?array
    {
        if ($row->shopify_variant_id) {
            return $client->query('query($id: ID!) { productVariant(id: $id) { inventoryItem { '.self::LEVELS.' } } }',
                ['id' => "gid://shopify/ProductVariant/{$row->shopify_variant_id}"])['productVariant']['inventoryItem'] ?? null;
        }

        return $client->query('query($id: ID!) { product(id: $id) { variants(first: 1) { nodes { inventoryItem { '.self::LEVELS.' } } } } }',
            ['id' => "gid://shopify/Product/{$row->shopify_product_id}"])['product']['variants']['nodes'][0]['inventoryItem'] ?? null;
    }

    /** Take the units from the location with the most, then the next; whatever is short goes on the first. */
    private function spread(array $item, int $delta): array
    {
        $levels = collect($item['inventoryLevels']['nodes'] ?? [])->filter(fn ($l) => $l['isActive'] ?? true)
            ->map(fn ($l) => ['at' => $l['location']['id'], 'have' => (int) ($l['quantities'][0]['quantity'] ?? 0)])
            ->sortByDesc('have')->values();
        if ($levels->isEmpty()) {
            return [];
        }
        $left = -$delta;
        $take = [];
        foreach ($levels as $l) {
            if ($left > 0 && ($n = min($left, max(0, $l['have']))) > 0) {
                $take[$l['at']] = $n;
                $left -= $n;
            }
        }
        if ($left > 0) {
            $take[$levels[0]['at']] = ($take[$levels[0]['at']] ?? 0) + $left;
        }

        return collect($take)->map(fn ($n, $at) => ['delta' => -$n, 'inventoryItemId' => $item['id'], 'locationId' => $at])->values()->all();
    }

    private function finish(ShopifyStockPush $row, string $status, ?string $why = null): bool
    {
        return $row->update(['status' => $status, 'error' => $why, 'sent_at' => $status === 'sent' ? now() : null]);
    }

    private function tryLater(ShopifyConnection $c, ShopifyStockPush $row, string $why): bool
    {
        $row->update(['attempts' => min(60000, $row->attempts + 1), 'error' => Str::limit($why, 280)]);

        return $row->created_at->lt(now()->subDays(self::GIVE_UP_DAYS)) && $row->attempts > 5
            ? $this->giveUp($c, $row, $why)
            : false;
    }

    /** Tell the seller plainly what to change by hand. */
    private function giveUp(ShopifyConnection $c, ShopifyStockPush $row, string $why): bool
    {
        $title = Str::limit((string) Product::withTrashed()->whereKey($row->product_id)->value('title'), 80);
        $c->update(['last_error' => Str::limit("Order {$row->reference}: Shopify stock for \"{$title}\" could not be changed. Please "
            .($row->delta < 0 ? 'lower' : 'raise').' it by '.abs($row->delta)." in Shopify yourself. Reason: {$why}", 480)]);

        return $this->finish($row, 'failed', Str::limit($why, 280));
    }
}
