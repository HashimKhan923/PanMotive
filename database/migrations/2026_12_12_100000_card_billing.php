<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saved-card billing: the buyer's card on file (for Subscribe & Save orders and
 * membership renewals) and a record of every membership payment.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'stripe_payment_method_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('stripe_payment_method_id')->nullable()->after('pm_last_four');
            });
        }

        if (! Schema::hasTable('membership_payments')) {
            Schema::create('membership_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('method', 10); // wallet | card
                $table->string('stripe_payment_intent_id')->nullable()->unique();
                $table->decimal('amount', 10, 2);
                $table->string('status', 12)->default('pending'); // pending | paid | failed
                $table->boolean('auto_renew')->default(true);
                $table->boolean('is_renewal')->default(false);
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_payments');
        if (Schema::hasColumn('users', 'stripe_payment_method_id')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('stripe_payment_method_id'));
        }
    }
};
