<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Chargebacks: a buyer disputed a card payment with their bank (Stripe charge.dispute.*). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('card_disputes')) {
            return;
        }

        Schema::create('card_disputes', function (Blueprint $table) {
            $table->id();
            $table->string('stripe_dispute_id')->unique();
            $table->string('stripe_payment_intent_id')->nullable()->index();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('membership_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('reason', 60)->nullable();
            $table->string('status', 40); // Stripe's dispute status
            $table->timestamp('evidence_due_by')->nullable();
            $table->string('outcome', 10)->nullable(); // won | lost
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_disputes');
    }
};
