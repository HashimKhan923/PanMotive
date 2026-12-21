<?php

namespace App\Jobs;

use App\Models\ShopifyConnection;
use App\Services\Shopify\ShopifyAuthException;
use App\Services\Shopify\ShopifyStockPusher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Sends a Shopify store the stock changes our orders made. On the default queue, not behind imports:
 * every second counts when it was the last one. What fails stays in the table and is retried by
 * `shopify:push-stock` every five minutes.
 */
class PushShopifyStock implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 280;

    public int $uniqueFor = 300;

    public function __construct(public int $connectionId) {}

    public function uniqueId(): string
    {
        return (string) $this->connectionId;
    }

    public function handle(ShopifyStockPusher $pusher): void
    {
        $c = ShopifyConnection::find($this->connectionId);
        if (! $c || ! $c->isConnected() || ! $c->canWriteStock()) {
            return; // the changes wait until the store is connected again
        }

        try {
            $pusher->push($c);
        } catch (ShopifyAuthException $e) {
            $c->update(['status' => 'error', 'last_error' => $e->getMessage(), 'sync_status' => 'idle']);
        }
    }
}
