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
        Schema::create('sp_records', function (Blueprint $table) {
            $table->id();
            $table->string('nis');
            $table->foreign('nis')->references('nis')->on('users')->onDelete('cascade');
            $table->integer('late_count'); // Jumlah keterlambatan
            $table->integer('month'); // Bulan (1-12)
            $table->integer('year'); // Tahun
            $table->text('sp_message'); // Isi SP yang dikirim
            $table->boolean('sent')->default(false); // Status pengiriman
            $table->timestamp('sent_at')->nullable(); // Waktu pengiriman
            $table->string('phone')->nullable(); // Nomor WA tujuan
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sp_records');
    }
};
