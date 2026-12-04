<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Adds "open_box" as an item condition (the column was an enum of new/used/refurbished). */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('condition', 20)->default('new')->change();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('condition', 20)->default('new')->change();
        });
    }
};
