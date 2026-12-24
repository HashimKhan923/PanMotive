<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each order line keeps its own share of what the buyer paid for shipping (and the tax on it),
 * so the seller who ships it is paid for it and a refund gives back only that line's shipping.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('shipping_amount', 10, 2)->default(0)->after('tax_amount');
            $table->decimal('shipping_tax_amount', 10, 2)->default(0)->after('shipping_amount');
            $table->boolean('shipping_refunded')->default(false)->after('shipping_tax_amount');
            $table->timestamp('shipping_kept_paid_at')->nullable()->after('shipping_refunded');
        });

        Schema::table('coupon_usages', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['shipping_amount', 'shipping_tax_amount', 'shipping_refunded', 'shipping_kept_paid_at']);
        });
    }
};
