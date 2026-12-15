<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\SellerProfile;
use Illuminate\Console\Command;

/** Recount every store's rating from the reviews shoppers can actually see (fixes ratings left over from deleted listings). */
class RefreshStoreRatings extends Command
{
    protected $signature = 'sellers:refresh-ratings';

    protected $description = "Recount each store's rating from published reviews on listings that still exist";

    public function handle(): int
    {
        $changed = 0;
        SellerProfile::query()->each(function (SellerProfile $sp) use (&$changed) {
            $before = [(float) $sp->rating, (int) $sp->rating_count];
            Product::refreshStoreRating((int) $sp->user_id);
            $sp->refresh();
            if ($before !== [(float) $sp->rating, (int) $sp->rating_count]) {
                $changed++;
                $this->line("{$sp->business_name}: {$before[0]} ({$before[1]}) → {$sp->rating} ({$sp->rating_count})");
            }
        });
        $this->info("{$changed} store rating(s) corrected.");

        return self::SUCCESS;
    }
}
