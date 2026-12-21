<?php

namespace App\Jobs;

use App\Models\Product;
use App\Models\ShopifyConnection;
use App\Services\Seller\ProductCsvImporter;
use App\Services\Shopify\ShopifyAuthException;
use App\Services\Shopify\ShopifyClient;
use App\Services\Shopify\ShopifyListingMatcher;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Compares a newly connected Shopify store with the listings the seller already has and saves the
 * counts. Reads only: no listing is touched until the seller presses "Start syncing".
 */
class PreviewShopifyStore implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public int $uniqueFor = 900;

    public function __construct(public int $connectionId)
    {
        $this->onQueue('imports');
    }

    public function uniqueId(): string
    {
        return (string) $this->connectionId;
    }

    public function handle(ShopifyListingMatcher $matcher): void
    {
        $c = ShopifyConnection::find($this->connectionId);
        if (! $c || ! $c->isConnected() || $c->approved_at) {
            return;
        }

        $client = ShopifyClient::for($c);
        $taken = [];
        $n = ['shopify' => 0, 'matched' => 0, 'new_live' => 0, 'new_hidden' => 0, 'not_parts' => 0, 'goes_live' => 0, 'goes_hidden' => 0];
        $after = null;
        try {
            do {
                $page = $client->query('query($after: String) { products(first: 25, after: $after) {
                    nodes { id title status isGiftCard variants(first: 10) { nodes { sku price inventoryItem { requiresShipping } } } }
                    pageInfo { hasNextPage endCursor } } }', ['after' => $after])['products'] ?? [];
                foreach ($page['nodes'] ?? [] as $sp) {
                    $n['shopify']++;
                    if (ProductCsvImporter::isAddOn((string) $sp['title'], (bool) ($sp['isGiftCard'] ?? false),
                        (bool) ($sp['variants']['nodes'][0]['inventoryItem']['requiresShipping'] ?? true))) {
                        $n['not_parts']++;

                        continue;
                    }
                    $live = ($sp['status'] ?? '') === 'ACTIVE' && collect($sp['variants']['nodes'] ?? [])->min(fn ($v) => (float) $v['price']) > 0;
                    $mine = $matcher->find($c->seller_id, (string) $sp['title'], array_column($sp['variants']['nodes'] ?? [], 'sku'), $taken);
                    if ($mine) {
                        $taken[] = $mine->id;
                        $n['matched']++;
                        $isLive = in_array($mine->status, ['active', 'pending_review'], true);
                        $n['goes_live'] += $live && ! $isLive ? 1 : 0;
                        $n['goes_hidden'] += ! $live && $isLive ? 1 : 0;
                    } else {
                        $n[$live ? 'new_live' : 'new_hidden']++;
                    }
                }
                $after = ($page['pageInfo']['hasNextPage'] ?? false) ? $page['pageInfo']['endCursor'] : null;
            } while ($after && $n['shopify'] < 50_000);
        } catch (ShopifyAuthException $e) {
            $c->update(['status' => 'error', 'last_error' => $e->getMessage(), 'sync_status' => 'idle']);

            return;
        }

        $n['only_here'] = Product::where('seller_id', $c->seller_id)->whereNotIn('id', $taken ?: [0])->count();
        $c->update(['preview' => $n, 'sync_status' => 'review']);
    }

    public function failed(?\Throwable $e): void
    {
        ShopifyConnection::whereKey($this->connectionId)->update([
            'sync_status' => 'review',
            'last_error' => 'Could not compare your Shopify store with your listings: '.\Illuminate\Support\Str::limit((string) $e?->getMessage(), 300),
        ]);
    }
}
