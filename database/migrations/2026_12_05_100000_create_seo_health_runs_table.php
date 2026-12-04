<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_health_runs', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20)->default('running');   // running | done | failed
            $table->unsignedTinyInteger('score')->nullable();
            $table->unsignedInteger('pages_checked')->default(0);
            $table->unsignedInteger('links_checked')->default(0);
            $table->json('issues')->nullable();
            $table->text('error')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_health_runs');
    }
};
