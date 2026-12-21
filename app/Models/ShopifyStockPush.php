<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One stock change owed to (or already made in) a connected Shopify store. */
class ShopifyStockPush extends Model
{
    /** Already counted in Panmotive's stock, not yet in Shopify's: held = waiting for payment, pending = to be sent. */
    public const UNSENT = ['held', 'pending'];

    protected $fillable = [
        'shopify_connection_id', 'order_item_id', 'reverses_id', 'product_id', 'shopify_product_id', 'shopify_variant_id',
        'delta', 'reference', 'status', 'changes', 'idempotency_key', 'attempts', 'error', 'sent_at',
    ];

    protected $casts = ['changes' => 'array', 'sent_at' => 'datetime'];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(ShopifyConnection::class, 'shopify_connection_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }
}
