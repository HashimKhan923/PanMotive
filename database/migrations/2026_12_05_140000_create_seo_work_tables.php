<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What shoppers type into Panmotive's own search box. No account, no IP: just the words.
        Schema::create('search_logs', function (Blueprint $table) {
            $table->id();
            $table->string('query', 120)->index();
            $table->unsignedInteger('results')->default(0);
            $table->foreignId('clicked_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        // The owner's weekly SEO jobs.
        Schema::create('seo_tasks', function (Blueprint $table) {
            $table->id();
            $table->date('week');
            $table->string('key', 191);
            $table->string('kind', 40);
            $table->string('title', 255);
            $table->text('body')->nullable();
            $table->string('url', 500)->nullable();
            $table->string('action', 60)->nullable();
            $table->unsignedSmallInteger('priority')->default(0);
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['week', 'key']);
        });

        // Searches the owner watches in the Rank Tracker, and their daily Google position.
        Schema::create('seo_tracked_keywords', function (Blueprint $table) {
            $table->id();
            $table->string('keyword', 120)->unique();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('seo_keyword_ranks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seo_tracked_keyword_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->decimal('position', 5, 1)->nullable();   // null = not seen on Google that day
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('impressions')->default(0);
            $table->unique(['seo_tracked_keyword_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_keyword_ranks');
        Schema::dropIfExists('seo_tracked_keywords');
        Schema::dropIfExists('seo_tasks');
        Schema::dropIfExists('search_logs');
    }
};
