<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One Site Health check-up (Admin → SEO → Site health). */
class SeoHealthRun extends Model
{
    protected $fillable = ['status', 'score', 'pages_checked', 'links_checked', 'issues', 'error', 'started_by', 'finished_at'];

    protected $casts = ['issues' => 'array', 'finished_at' => 'datetime'];

    /** A check still marked running after 30 minutes died (server restart, timeout). */
    public function isRunning(): bool
    {
        return $this->status === 'running' && $this->created_at?->gt(now()->subMinutes(30));
    }

    public function grade(): array
    {
        return match (true) {
            $this->score === null => ['label' => 'No score', 'tone' => 'none'],
            $this->score >= 85 => ['label' => 'Healthy', 'tone' => 'good'],
            $this->score >= 60 => ['label' => 'Needs work', 'tone' => 'watch'],
            default => ['label' => 'Poor', 'tone' => 'poor'],
        };
    }
}
