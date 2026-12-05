<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Shop pages waiting to be sent to IndexNow (kept in the database so a deploy's cache clear can't lose them). */
    public function up(): void
    {
        Schema::create('indexnow_queue', function (Blueprint $table) {
            $table->id();
            $table->char('url_hash', 40)->unique();
            $table->string('url', 1000);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('indexnow_queue');
    }
};
