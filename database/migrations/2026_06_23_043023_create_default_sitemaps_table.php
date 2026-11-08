<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('default_sitemaps', function (Blueprint $table) {
            $table->id();
            $table->string('path', 255)->unique();
            $table->string('frequency', 20)->default('weekly');
            $table->decimal('priority', 2, 1)->default(1.0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('default_sitemaps');
    }
};
