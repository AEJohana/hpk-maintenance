<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mstrs_reminder_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->unique()->constrained('mstrs_branches')->cascadeOnDelete();
            $table->boolean('enabled')->default(true);
            $table->string('start_time', 5)->default('07:30');
            $table->string('end_time', 5)->default('16:00');
            $table->unsignedSmallInteger('repeat_minutes')->default(30);
            $table->json('weekdays')->nullable();
            $table->boolean('sound_enabled')->default(true);
            $table->string('title', 120)->default('Pengingat Pemeriksaan Harian');
            $table->text('message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mstrs_reminder_settings');
    }
};
