<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            DB::statement("
            ALTER TABLE transactions
            MODIFY reason VARCHAR(255) NOT NULL
        ");
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            DB::statement("
            ALTER TABLE transactions
            MODIFY reason ENUM(
                'Uploading video',
                'Promoting YouTube Link',
                'Onsite account creation'
            ) NOT NULL
        ");
        });
    }
};
