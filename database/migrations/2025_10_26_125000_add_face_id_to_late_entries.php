<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('late_entries', function (Blueprint $table) {
            // Tambah field face_id untuk Face ID users
            $table->string('face_id')->nullable()->after('rfid_id');
            
            // Tambah field method untuk tracking RFID atau Face ID
            $table->enum('method', ['rfid', 'face_id'])->default('rfid')->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('late_entries', function (Blueprint $table) {
            $table->dropColumn(['face_id', 'method']);
        });
    }
};
