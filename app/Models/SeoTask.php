<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One job on the owner's Weekly SEO To-Do (App\Services\Seo\WeeklyTodo). */
class SeoTask extends Model
{
    protected $fillable = ['week', 'key', 'kind', 'title', 'body', 'url', 'action', 'priority', 'done_at', 'done_by'];

    // "week" stays a plain Y-m-d string (the Monday), so lookups by week match on every database.
    protected $casts = ['done_at' => 'datetime'];
}
