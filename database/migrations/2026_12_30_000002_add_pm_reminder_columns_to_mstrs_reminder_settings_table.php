<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mstrs_reminder_settings', function (Blueprint $table) {
            $table->boolean('pm_enabled')->default(true)->after('message');
            $table->unsignedSmallInteger('pm_lead_days')->default(7)->after('pm_enabled');
            $table->unsignedSmallInteger('pm_repeat_minutes')->default(60)->after('pm_lead_days');
            $table->boolean('pm_sound_enabled')->default(true)->after('pm_repeat_minutes');
            $table->boolean('pm_notify_approval')->default(true)->after('pm_sound_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('mstrs_reminder_settings', function (Blueprint $table) {
            $table->dropColumn([
                'pm_enabled',
                'pm_lead_days',
                'pm_repeat_minutes',
                'pm_sound_enabled',
                'pm_notify_approval',
            ]);
        });
    }
};
