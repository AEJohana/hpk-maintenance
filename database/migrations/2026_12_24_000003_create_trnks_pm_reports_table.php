<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trnks_pm_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('mstrs_branches')->restrictOnDelete();
            $table->string('report_code', 40)->unique();
            $table->foreignId('machine_id')->constrained('mstrs_machines')->restrictOnDelete();
            $table->foreignId('pm_form_id')->constrained('mstrs_pm_forms')->restrictOnDelete();
            $table->foreignId('pm_excel_template_id')->nullable()->constrained('mstrs_pm_excel_templates')->nullOnDelete();
            $table->string('period', 30);
            $table->date('inspection_date');

            $table->string('location_snapshot', 150)->nullable();
            $table->json('machine_snapshot');
            $table->json('form_snapshot');
            $table->json('answers')->nullable();
            $table->json('photos')->nullable();
            $table->text('notes')->nullable();

            // Workflow Status & Approval 2 Tahap
            $table->string('status', 32)->default('draft');
            $table->foreignId('created_by')->constrained('mstrs_users')->restrictOnDelete();
            $table->string('created_by_name', 120);
            $table->timestamp('submitted_at')->nullable();

            // Tahap 1: Pemeriksaan
            $table->foreignId('examined_by')->nullable()->constrained('mstrs_users')->restrictOnDelete();
            $table->string('examined_by_name', 120)->nullable();
            $table->timestamp('examined_at')->nullable();
            $table->text('examination_note')->nullable();
            $table->string('examination_signature_path', 255)->nullable();

            // Tahap 2: Persetujuan
            $table->foreignId('approved_by')->nullable()->constrained('mstrs_users')->restrictOnDelete();
            $table->string('approved_by_name', 120)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->text('approval_note')->nullable();
            $table->string('approval_signature_path', 255)->nullable();

            // Output Dokumen & Status Print
            $table->string('output_status', 24)->default('not_ready');
            $table->string('final_xlsx_path', 255)->nullable();
            $table->string('final_pdf_path', 255)->nullable();
            $table->text('output_error')->nullable();
            $table->timestamp('printed_at')->nullable();
            $table->foreignId('printed_by')->nullable()->constrained('mstrs_users')->nullOnDelete();
            $table->unsignedInteger('print_count')->default(0);

            $table->timestamps();

            $table->index(['branch_id', 'status', 'inspection_date'], 'trnks_pm_reports_branch_status_date_idx');
            $table->index(['machine_id', 'period', 'inspection_date'], 'trnks_pm_reports_machine_period_date_idx');
            $table->index(['pm_form_id', 'period'], 'trnks_pm_reports_form_period_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trnks_pm_reports');
    }
};
