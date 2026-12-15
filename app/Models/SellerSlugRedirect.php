<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An old store address that forwards to the store's current one. */
class SellerSlugRedirect extends Model
{
    protected $fillable = ['seller_profile_id', 'old_slug'];

    public function sellerProfile(): BelongsTo
    {
        return $this->belongsTo(SellerProfile::class);
    }
}
