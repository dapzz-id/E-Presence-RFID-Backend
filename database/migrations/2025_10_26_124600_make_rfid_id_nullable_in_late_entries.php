<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('late_entries', function (Blueprint $table) {
            // Make rfid_id nullable for Face ID users
            $table->string('rfid_id')->nullable()->change();
            
            // Add method field to track if it's from RFID or Face ID
            $table->enum('method', ['rfid', 'face_id'])->default('rfid')->after('type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('late_entries', function (Blueprint $table) {
            $table->string('rfid_id')->nullable(false)->change();
            $table->dropColumn('method');
        });
    }
};
