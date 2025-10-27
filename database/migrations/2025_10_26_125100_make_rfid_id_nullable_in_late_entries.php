<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('late_entries', function (Blueprint $table) {
            // Buat rfid_id nullable untuk Face ID users
            $table->string('rfid_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('late_entries', function (Blueprint $table) {
            $table->string('rfid_id')->nullable(false)->change();
        });
    }
};
