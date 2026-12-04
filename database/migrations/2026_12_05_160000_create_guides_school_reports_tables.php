<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How-to articles on panmotive.com/guides, written by the owner (Admin → SEO → Guides).
        Schema::create('guides', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->string('slug', 191)->unique();
            $table->string('seo_title', 120)->nullable();
            $table->string('excerpt', 300)->nullable();        // Google description + card text
            $table->string('focus_keyword', 120)->nullable();
            $table->longText('body')->nullable();               // sanitised HTML
            $table->string('cover_path')->nullable();
            $table->string('parts_path', 191)->nullable();      // /parts/… page whose live parts show under the guide
            $table->string('status', 20)->default('draft');     // draft | published
            $table->timestamp('published_at')->nullable()->index();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // SEO School lessons an admin has finished.
        Schema::create('seo_lessons_done', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('lesson', 60);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'lesson']);
        });

        // One saved Monthly SEO Report per month.
        Schema::create('seo_reports', function (Blueprint $table) {
            $table->id();
            $table->string('month', 7)->unique();   // 2026-11
            $table->json('data');
            $table->timestamp('emailed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_reports');
        Schema::dropIfExists('seo_lessons_done');
        Schema::dropIfExists('guides');
    }
};
