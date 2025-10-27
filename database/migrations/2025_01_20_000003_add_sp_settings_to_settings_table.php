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
        Schema::table('settings', function (Blueprint $table) {
            $table->boolean('sp_enabled')->default(false)->after('face_confidence_threshold');
            $table->integer('sp_max_late_per_month')->default(3)->after('sp_enabled');
            $table->text('sp_template')->nullable()->after('sp_max_late_per_month');
            $table->boolean('whatsapp_notification_enabled')->default(false)->after('sp_template');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['sp_enabled', 'sp_max_late_per_month', 'sp_template', 'whatsapp_notification_enabled']);
        });
    }
};
