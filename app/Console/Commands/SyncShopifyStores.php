<?php

namespace App\Console\Commands;

use App\Jobs\SyncShopifyStore;
use App\Models\ShopifyConnection;
use Illuminate\Console\Command;

/**
 * Nightly safety net for connected Shopify stores: catches any update that never reached us, and keeps
 * a quiet store's access alive (Shopify's renewal key runs out after 90 days without use).
 */
class SyncShopifyStores extends Command
{
    protected $signature = 'shopify:sync';

    protected $description = 'Check every connected Shopify store for changes that were missed';

    public function handle(): int
    {
        $ids = ShopifyConnection::where('status', 'connected')->whereNotNull('approved_at')->pluck('id');
        $ids->each(fn ($id) => SyncShopifyStore::dispatch($id));
        $this->info("Queued {$ids->count()} store(s).");

        return self::SUCCESS;
    }
}
