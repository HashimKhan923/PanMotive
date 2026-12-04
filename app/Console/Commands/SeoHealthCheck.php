<?php

namespace App\Console\Commands;

use App\Models\SeoHealthRun;
use App\Services\Seo\SiteHealth;
use Illuminate\Console\Command;

/**
 * Runs the Site Health check-up. Weekly on its own, and every minute it picks up a check the owner
 * asked for with "Run check now". It runs here (not on the queue) because a full check takes a few
 * minutes and the queue stops jobs after 90 seconds.
 */
class SeoHealthCheck extends Command
{
    protected $signature = 'seo:health {--pending : Only run a check that was requested from the admin}';

    protected $description = 'Check the shop the way Google sees it and save a Site Health report';

    public function handle(): int
    {
        if ($this->option('pending')) {
            $run = SeoHealthRun::where('status', 'queued')->oldest()->first();
            if (! $run) {
                return self::SUCCESS;
            }
            $run->update(['status' => 'running']);
        } else {
            $run = SeoHealthRun::create(['status' => 'running']);
        }

        try {
            $result = app(SiteHealth::class)->run();
            $run->update([
                'status' => 'done', 'score' => $result['score'], 'pages_checked' => $result['pages'],
                'links_checked' => $result['links'], 'issues' => $result['issues'], 'finished_at' => now(),
            ]);
            $this->info("Site Health score {$result['score']} — {$result['pages']} pages, {$result['links']} links, ".count($result['issues']).' kinds of problem.');
        } catch (\Throwable $e) {
            report($e);
            $run->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500), 'finished_at' => now()]);
            $this->error('Site Health check failed: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            // Keep the last 12 check-ups for the score history.
            SeoHealthRun::whereNotIn('id', SeoHealthRun::latest('id')->take(12)->pluck('id'))->delete();
        }

        return self::SUCCESS;
    }
}
