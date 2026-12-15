<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-off repair (2026-12-15): the CSV importer read Shopify's "Variant Grams" as kilograms when the
 * shop displayed weights in kg/lb, so those listings were stored 1,000x too heavy (a 1 lb towel
 * as 453.59 lb). No real car part here weighs over 150 lb, so anything above that is divided by 1,000.
 */
class FixGramWeights extends Command
{
    protected $signature = 'products:fix-gram-weights {--dry-run : Show what would change without saving}';

    protected $description = 'Divide listing weights stored 1,000x too heavy by the old importer (over 150 lb) by 1,000';

    public function handle(): int
    {
        $rows = Product::withTrashed()->where('weight_lbs', '>', 150)->get(['id', 'title', 'weight_lbs']);
        foreach ($rows->take(10) as $p) {
            $this->line(sprintf('#%d %s lb -> %s lb  %s', $p->id, $p->weight_lbs, round($p->weight_lbs / 1000, 2), mb_substr($p->title, 0, 60)));
        }
        $this->info($rows->count().' listing(s) '.($this->option('dry-run') ? 'would be' : 'were').' corrected.');

        if (! $this->option('dry-run') && $rows->isNotEmpty()) {
            // Straight update: no "listing changed" side effects (search reindex, IndexNow, catalogue version) for a unit fix.
            DB::table('products')->whereIn('id', $rows->pluck('id'))->update(['weight_lbs' => DB::raw('ROUND(weight_lbs / 1000, 2)')]);
        }

        return self::SUCCESS;
    }
}
