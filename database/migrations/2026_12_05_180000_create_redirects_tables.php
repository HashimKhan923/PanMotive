<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Old shop address → new address (Admin → SEO → Redirects).
        Schema::create('redirects', function (Blueprint $table) {
            $table->id();
            $table->string('from_path', 191)->unique();
            $table->string('to_path', 500);
            $table->unsignedSmallInteger('status_code')->default(301);
            $table->string('source', 20)->default('manual');   // manual | guide | suggested
            $table->unsignedInteger('hits')->default(0);
            $table->timestamp('last_hit_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Shop addresses people (and Google) asked for that don't exist, counted.
        Schema::create('not_found_logs', function (Blueprint $table) {
            $table->id();
            $table->string('path', 191)->unique();
            $table->unsignedInteger('hits')->default(0);
            $table->string('referrer', 300)->nullable();
            $table->boolean('ignored')->default(false);
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('not_found_logs');
        Schema::dropIfExists('redirects');
    }
};
