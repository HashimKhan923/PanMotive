<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// New listings no longer offer Subscribe & Save unless the seller turns it on: a repeat delivery
// only makes sense for parts people reorder (fluids, filters, wipers), not tail lights or mirrors.
// Existing listings keep whatever they have.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('subscription_enabled')->default(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('subscription_enabled')->default(true)->change();
        });
    }
};
