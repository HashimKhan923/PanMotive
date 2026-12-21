<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Lets the admin health page see that the scheduler is really running.
Schedule::call(fn () => \App\Support\Heartbeat::beat('scheduler'))->everyMinute()->name('system-heartbeat');

Schedule::command('orders:auto-confirm-deliveries')->daily();
Schedule::command('shopify:sync')->dailyAt('04:00')->withoutOverlapping(60);
Schedule::command('shopify:push-stock')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('sellers:remind-unfinished')->hourlyAt(35)->withoutOverlapping();
// Expired app sign-in tokens (older than sanctum.expiration) are deleted.
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('carts:send-abandoned-reminders')->hourly();
// Browse reminder, add-your-car tip, did-it-fit check, win-back. Runs at :20 so it doesn't pile on the hour.
Schedule::command('emails:lifecycle')->hourlyAt(20)->withoutOverlapping();
Schedule::command('marketplace:maintain')->hourly();

// Photo folders left in the bucket with no photo record (deleted listings mid-download etc.).
Schedule::command('media:sweep-orphans')->weeklyOn(0, '04:30')->withoutOverlapping();

// Backups (spatie/laravel-backup → s3-backups disk).
Schedule::command('backup:clean')->dailyAt('01:00');
Schedule::command('backup:run')->dailyAt('02:00');
Schedule::command('backup:monitor')->dailyAt('03:00');

// SEO Site Health: weekly check-up, plus any check the owner asked for from the admin.
Schedule::command('seo:health')->weeklyOn(1, '05:30')->withoutOverlapping(60);
Schedule::command('seo:health --pending')->everyMinute()->withoutOverlapping(60)->runInBackground();
// SEO: Rank Tracker readings, the weekly To-Do (picked on Monday's first run) and search-log pruning.
Schedule::command('seo:daily')->dailyAt('06:15')->withoutOverlapping(60);
// SEO: last month's report on the 3rd (Google's numbers are final by then).
Schedule::command('seo:monthly-report')->monthlyOn(3, '07:00')->withoutOverlapping(60);
// SEO: tell Bing & co. about changed listings and guides (IndexNow), in small batches.
Schedule::command('seo:indexnow')->everyTenMinutes()->withoutOverlapping(10);
