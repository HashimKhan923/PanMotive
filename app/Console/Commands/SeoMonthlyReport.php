<?php

namespace App\Console\Commands;

use App\Notifications\SeoMonthlyReportReady;
use App\Services\Seo\MonthlyReport;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/** Builds last month's SEO report (on the 3rd, when Google's numbers are final) and emails it once. */
class SeoMonthlyReport extends Command
{
    protected $signature = 'seo:monthly-report {--month= : YYYY-MM, default last month} {--no-email}';

    protected $description = 'Build and save the Monthly SEO Report, and email it if an address is set';

    public function handle(MonthlyReport $builder): int
    {
        $month = $this->option('month') ? Carbon::createFromFormat('Y-m-d', $this->option('month').'-01') : now()->subMonthNoOverflow();
        $report = $builder->build($month);
        $this->info('Saved the report for '.$report->data['month'].'.');

        $to = (string) config('seo.report_email');
        if (! $this->option('no-email') && $to !== '' && ! $report->emailed_at) {
            Notification::route('mail', $to)->notify(new SeoMonthlyReportReady($report));
            $report->update(['emailed_at' => now()]);
            $this->info('Emailed.');
        }

        return self::SUCCESS;
    }
}
