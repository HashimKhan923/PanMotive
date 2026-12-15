<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A store's web address follows its name. When a store is renamed, its old address is kept here
 * so every old link (shared posts, emails, Google) forwards to the new one — and no other store
 * can take that old address.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_slug_redirects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_profile_id')->constrained()->cascadeOnDelete();
            $table->string('old_slug')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_slug_redirects');
    }
};
