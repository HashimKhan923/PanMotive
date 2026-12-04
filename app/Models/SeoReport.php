<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A saved Monthly SEO Report (App\Services\Seo\MonthlyReport). */
class SeoReport extends Model
{
    protected $fillable = ['month', 'data', 'emailed_at'];

    protected $casts = ['data' => 'array', 'emailed_at' => 'datetime'];
}
