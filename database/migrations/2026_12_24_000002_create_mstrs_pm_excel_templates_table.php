<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mstrs_pm_excel_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('mstrs_branches')->restrictOnDelete();
            $table->foreignId('pm_form_id')->constrained('mstrs_pm_forms')->restrictOnDelete();
            $table->string('period', 30);
            $table->string('brand_filter', 100)->nullable();
            $table->string('name', 180);
            $table->string('document_code', 120)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('file_path', 255);
            $table->string('original_filename', 255);
            $table->json('detected_tags')->nullable();
            $table->json('tag_validation')->nullable();
            $table->boolean('active')->default(true);
            $table->foreignId('uploaded_by')->nullable()->constrained('mstrs_users')->nullOnDelete();
            $table->timestamps();

            $table->index(['pm_form_id', 'period', 'active'], 'mstrs_pm_tpl_form_period_active_idx');
            $table->index(['branch_id', 'active'], 'mstrs_pm_tpl_branch_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mstrs_pm_excel_templates');
    }
};
