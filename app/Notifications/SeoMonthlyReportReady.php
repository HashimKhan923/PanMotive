<?php

namespace App\Notifications;

use App\Models\SeoReport;
use App\Notifications\Concerns\QueuesEmail;
use App\Notifications\Messages\PanmotiveMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** The Monthly SEO Report, emailed to the address set on Admin → SEO → Reports. */
class SeoMonthlyReportReady extends Notification implements ShouldQueue
{
    use Queueable, QueuesEmail;

    public function __construct(public SeoReport $report) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): PanmotiveMail
    {
        $d = $this->report->data;
        $g = $d['google']['now'] ?? null;
        $s = $d['site'];

        $mail = PanmotiveMail::to($notifiable)
            ->subject('Your SEO report for '.$d['month'])
            ->preheader($g ? number_format($g['clicks']).' clicks from Google in '.$d['month'] : 'How Panmotive did in '.$d['month'])
            ->line('Here is how Panmotive did in '.$d['month'].'.')
            ->facts(array_filter([
                'Clicks from Google' => $g ? number_format($g['clicks']) : null,
                'Times seen on Google' => $g ? number_format($g['impressions']) : null,
                'Average position' => $g && $g['position'] ? (string) $g['position'] : null,
                'Site Health score' => $s['health'] !== null ? $s['health'].'/100' : null,
                'Listings on Google' => number_format($s['listingsOnGoogle']).' of '.number_format($s['listingsLive']),
                'Guides published' => (string) count($s['guides']),
                'To-Do jobs done' => $s['jobsDone'].' of '.$s['jobsTotal'],
            ]), 'The month in numbers')
            ->facts($d['recommendations'], 'Focus on next month');

        return $mail->action('Read the full report', route('admin.seo.reports.show', $this->report->month))
            ->reason('You get this because your address is set to receive the monthly SEO report on Admin → SEO → Reports.');
    }
}
