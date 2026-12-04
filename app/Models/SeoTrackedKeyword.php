<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A Google search the owner watches in the Rank Tracker. */
class SeoTrackedKeyword extends Model
{
    public const LIMIT = 50;

    protected $fillable = ['keyword', 'added_by'];

    public function ranks(): HasMany
    {
        return $this->hasMany(SeoKeywordRank::class);
    }
}
