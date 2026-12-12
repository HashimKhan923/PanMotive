<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CardDispute extends Model
{
    protected $fillable = ['stripe_dispute_id', 'stripe_payment_intent_id', 'order_id', 'membership_payment_id', 'amount', 'reason', 'status', 'evidence_due_by', 'outcome', 'closed_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'evidence_due_by' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Does a chargeback hold this order's payouts? While it's open, and after it's lost
     * until the admin decides ("Release held payouts" sets the outcome to absorbed).
     */
    public static function openOn(int $orderId): bool
    {
        return static::where('order_id', $orderId)
            ->where(fn ($q) => $q->whereNull('closed_at')->orWhere('outcome', 'lost'))
            ->exists();
    }
}
