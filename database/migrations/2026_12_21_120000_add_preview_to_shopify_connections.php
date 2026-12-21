<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A seller who already has listings sees what connecting Shopify would do, and starts the sync themselves. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shopify_connections', function (Blueprint $table) {
            $table->json('preview')->nullable()->after('sync_done');
            $table->timestamp('approved_at')->nullable()->after('preview'); // nothing is written before this
        });
    }

    public function down(): void
    {
        Schema::table('shopify_connections', fn (Blueprint $t) => $t->dropColumn(['preview', 'approved_at']));
    }
};
