<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trnks_pm_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('mstrs_branches')->restrictOnDelete();
            $table->foreignId('machine_id')->constrained('mstrs_machines')->cascadeOnDelete();
            $table->foreignId('pm_form_id')->constrained('mstrs_pm_forms')->cascadeOnDelete();
            $table->string('period', 30);
            $table->date('next_due_date');
            $table->date('previous_due_date')->nullable();
            $table->date('last_completed_date')->nullable();
            $table->foreignId('last_report_id')->nullable()->constrained('trnks_pm_reports')->nullOnDelete();
            $table->string('notes', 255)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['machine_id', 'pm_form_id', 'period'], 'trnks_pm_schedules_machine_form_period_uq');
            $table->index(['branch_id', 'active', 'next_due_date'], 'trnks_pm_schedules_branch_active_due_idx');
            $table->index(['pm_form_id', 'period', 'next_due_date'], 'trnks_pm_schedules_form_period_due_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trnks_pm_schedules');
    }
};
