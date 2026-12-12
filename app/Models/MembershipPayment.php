<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MembershipPayment extends Model
{
    protected $fillable = ['user_id', 'method', 'stripe_payment_intent_id', 'amount', 'status', 'auto_renew', 'is_renewal', 'paid_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'auto_renew' => 'boolean', 'is_renewal' => 'boolean', 'paid_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
