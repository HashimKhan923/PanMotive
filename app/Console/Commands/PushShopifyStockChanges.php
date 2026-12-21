<?php

namespace App\Console\Commands;

use App\Services\Shopify\ShopifyStockPusher;
use Illuminate\Console\Command;

/** Retries stock changes that haven't reached Shopify yet (it was down, or a job was lost). */
class PushShopifyStockChanges extends Command
{
    protected $signature = 'shopify:push-stock';

    protected $description = 'Send connected Shopify stores any stock changes from orders they have not received yet';

    public function handle(ShopifyStockPusher $pusher): int
    {
        $this->info("Queued {$pusher->sweep()} store(s).");

        return self::SUCCESS;
    }
}
