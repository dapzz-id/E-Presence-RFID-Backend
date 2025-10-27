<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Drop foreign key constraint dulu
        Schema::table('late_entries', function (Blueprint $table) {
            $table->dropForeign(['rfid_id']);
        });
        
        // Buat rfid_id nullable
        DB::statement('ALTER TABLE late_entries MODIFY rfid_id VARCHAR(255) NULL');
    }

    public function down(): void
    {
        // Kembalikan not null
        DB::statement('ALTER TABLE late_entries MODIFY rfid_id VARCHAR(255) NOT NULL');
        
        // Kembalikan foreign key
        Schema::table('late_entries', function (Blueprint $table) {
            $table->foreign('rfid_id')
                  ->references('rfid_id')
                  ->on('users')
                  ->onDelete('cascade')
                  ->onUpdate('cascade');
        });
    }
};
