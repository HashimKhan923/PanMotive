<?php

namespace App\Console\Commands;

use App\Services\Seo\IndexNow;
use Illuminate\Console\Command;

/** Sends the waiting list of changed shop pages to IndexNow (Bing, Yandex, Seznam, Naver). */
class SeoIndexNow extends Command
{
    protected $signature = 'seo:indexnow';

    protected $description = 'Tell search engines (IndexNow) about shop pages that changed';

    public function handle(IndexNow $indexNow): int
    {
        $this->info('IndexNow: '.$indexNow->flush().' addresses sent.');

        return self::SUCCESS;
    }
}
