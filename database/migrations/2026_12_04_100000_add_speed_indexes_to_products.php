<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Speed: product pages look listings up by slug alone (the old unique index leads with seller_id,
 * so it couldn't be used), and "newest listings" lists sort by created_at within active ones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->index('slug', 'products_slug_lookup_index');
            $table->index(['status', 'created_at'], 'products_status_created_index');
            $table->index(['seller_id', 'status'], 'products_seller_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_slug_lookup_index');
            $table->dropIndex('products_status_created_index');
            $table->dropIndex('products_seller_status_index');
        });
    }
};
