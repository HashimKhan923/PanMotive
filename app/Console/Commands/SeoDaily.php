<?php

namespace App\Console\Commands;

use App\Models\SearchLog;
use App\Services\Seo\RankTracker;
use App\Services\Seo\WeeklyTodo;
use Illuminate\Console\Command;

/** Daily SEO housekeeping: Rank Tracker positions, this week's To-Do, and old site searches removed. */
class SeoDaily extends Command
{
    protected $signature = 'seo:daily';

    protected $description = 'Update the Rank Tracker, pick this week\'s SEO jobs and prune old site-search logs';

    public function handle(RankTracker $ranks, WeeklyTodo $todo): int
    {
        try {
            $this->info('Rank Tracker: '.$ranks->sync().' daily readings saved.');
        } catch (\Throwable $e) {
            report($e);
            $this->warn('Rank Tracker skipped: '.$e->getMessage());
        }

        $this->info('To-Do: '.$todo->current()->count().' jobs this week.');
        $this->info('Old site searches removed: '.SearchLog::where('created_at', '<', now()->subDays(180))->delete());
        $this->info('Old "not found" addresses removed: '.\App\Models\NotFoundLog::where('last_seen_at', '<', now()->subDays(120))->delete());

        return self::SUCCESS;
    }
}
