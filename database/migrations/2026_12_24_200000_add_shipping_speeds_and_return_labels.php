<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Faster shipping the buyer can choose (like eBay and Etsy: Standard, Expedited, One-day, each
 * with the seller's own extra price), and prepaid return labels on returns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipping_policies', function (Blueprint $table) {
            $table->decimal('expedited_extra', 10, 2)->nullable()->after('free_over');
            $table->decimal('express_extra', 10, 2)->nullable()->after('expedited_extra');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('shipping_speed', 20)->default('standard')->after('shipping_kept_paid_at');
            $table->decimal('return_label_fee', 10, 2)->default(0)->after('label_fee');
        });

        Schema::table('return_requests', function (Blueprint $table) {
            $table->string('label_paid_by', 10)->nullable()->after('fit_guarantee');   // seller | buyer
            $table->decimal('label_cost', 10, 2)->nullable()->after('label_paid_by');
            $table->string('label_carrier', 40)->nullable()->after('label_cost');
            $table->string('label_tracking', 80)->nullable()->after('label_carrier');
            $table->string('label_url', 500)->nullable()->after('label_tracking');
            $table->string('label_shipment_id', 80)->nullable()->after('label_url');
        });
    }

    public function down(): void
    {
        Schema::table('shipping_policies', fn (Blueprint $t) => $t->dropColumn(['expedited_extra', 'express_extra']));
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn(['shipping_speed', 'return_label_fee']));
        Schema::table('return_requests', fn (Blueprint $t) => $t->dropColumn(['label_paid_by', 'label_cost', 'label_carrier', 'label_tracking', 'label_url', 'label_shipment_id']));
    }
};
