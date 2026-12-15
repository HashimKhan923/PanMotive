<?php

namespace App\Console\Commands;

use App\Models\SellerProfile;
use Illuminate\Console\Command;

/**
 * Give every store a web address that matches its name (old addresses keep forwarding).
 * Needed once for stores renamed before addresses followed the name.
 */
class SyncStoreSlugs extends Command
{
    protected $signature = 'sellers:sync-slugs {--dry-run : List the changes without making them}';

    protected $description = 'Make each store address match its store name, keeping old addresses as redirects';

    public function handle(): int
    {
        $changed = 0;
        SellerProfile::whereNotNull('business_name')->orderBy('id')->each(function (SellerProfile $p) use (&$changed) {
            if (SellerProfile::slugFitsName((string) $p->slug, $p->business_name)) {
                return;
            }
            $new = SellerProfile::uniqueSlug($p->business_name, $p->id);
            $this->line("{$p->business_name}: /sellers/{$p->slug} -> /sellers/{$new}");
            $changed++;
            if (! $this->option('dry-run')) {
                $p->slug = $new;
                $p->save();
            }
        });

        $this->info(($this->option('dry-run') ? 'Would change ' : 'Changed ').$changed.' store address(es).');

        return self::SUCCESS;
    }
}
