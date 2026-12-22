<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trnks_inspections', function (Blueprint $table) {
            $table->string('completion_photo_path', 255)->nullable()->after('photos');
            $table->timestamp('completion_photo_taken_at')->nullable()->after('completion_photo_path');
        });
    }

    public function down(): void
    {
        Schema::table('trnks_inspections', function (Blueprint $table) {
            $table->dropColumn(['completion_photo_path', 'completion_photo_taken_at']);
        });
    }
};
