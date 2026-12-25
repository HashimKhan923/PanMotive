<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // "Keep my own weights on Panmotive": the Shopify sync stops overwriting product weights.
    public function up(): void
    {
        Schema::table('shopify_connections', function (Blueprint $table) {
            $table->boolean('keep_own_weights')->default(false)->after('approved_at');
        });
    }

    public function down(): void
    {
        Schema::table('shopify_connections', function (Blueprint $table) {
            $table->dropColumn('keep_own_weights');
        });
    }
};
