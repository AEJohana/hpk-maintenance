<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mstrs_pm_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('mstrs_branches')->restrictOnDelete();
            $table->string('code', 60)->nullable();
            $table->string('name', 180);
            $table->string('source_sheet_name', 180)->nullable();
            $table->text('description')->nullable();
            $table->json('supported_periods');
            $table->json('schema');
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'name'], 'mstrs_pm_forms_branch_name_uq');
            $table->index(['branch_id', 'active'], 'mstrs_pm_forms_branch_active_idx');
        });

        Schema::create('mstrs_pm_form_machines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pm_form_id')->constrained('mstrs_pm_forms')->cascadeOnDelete();
            $table->foreignId('machine_id')->constrained('mstrs_machines')->cascadeOnDelete();
            $table->string('default_period', 30)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['pm_form_id', 'machine_id'], 'mstrs_pm_form_machines_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mstrs_pm_form_machines');
        Schema::dropIfExists('mstrs_pm_forms');
    }
};
