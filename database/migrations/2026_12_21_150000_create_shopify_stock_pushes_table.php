<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock changes Panmotive owes a connected Shopify store: a sale here takes units out there, a
 * cancellation or return puts them back. One row per change, so each is sent exactly once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shopify_stock_pushes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shopify_connection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('reverses_id')->nullable()->unique(); // the sale this puts back
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('shopify_product_id');
            $table->unsignedBigInteger('shopify_variant_id')->nullable();    // null: sold without options
            $table->integer('delta');
            $table->string('reference', 60)->nullable();                     // order number
            $table->string('status', 12)->default('held');                   // held | pending | sent | skipped | failed | cancelled
            $table->json('changes')->nullable();                             // what was sent, per Shopify location
            $table->uuid('idempotency_key');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('error', 300)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['shopify_connection_id', 'status']);
            $table->index(['product_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopify_stock_pushes');
    }
};
