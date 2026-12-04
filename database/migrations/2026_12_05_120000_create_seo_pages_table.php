<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The owner's own words for a vehicle/category/brand page (blank = automatic text). */
    public function up(): void
    {
        Schema::create('seo_pages', function (Blueprint $table) {
            $table->id();
            $table->string('path', 191)->unique();   // /parts/honda/civic/2018
            $table->string('title', 120)->nullable();
            $table->string('meta_description', 300)->nullable();
            $table->string('heading', 120)->nullable();
            $table->text('intro')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_pages');
    }
};
