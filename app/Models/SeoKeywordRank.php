<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Where Panmotive ranked on Google for a tracked search on one day (from Search Console). */
class SeoKeywordRank extends Model
{
    public $timestamps = false;

    protected $fillable = ['seo_tracked_keyword_id', 'date', 'position', 'clicks', 'impressions'];

    // Stored as a plain date (no time), so "same day" lookups match on every database.
    protected $dateFormat = 'Y-m-d';

    protected $casts = ['date' => 'date', 'position' => 'float'];
}
