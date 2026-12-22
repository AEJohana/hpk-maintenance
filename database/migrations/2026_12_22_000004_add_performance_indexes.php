<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mstrs_machines', function (Blueprint $table) {
            $table->index(['active', 'branch_id', 'location_id'], 'idx_machines_active_branch_loc');
            $table->index(['active', 'department_id'], 'idx_machines_active_dept');
            $table->index(['name', 'code'], 'idx_machines_name_code');
        });

        Schema::table('trnks_inspections', function (Blueprint $table) {
            $table->index(['inspection_date', 'period', 'status'], 'idx_inspections_date_period_status');
            $table->index(['status', 'submitted_at'], 'idx_inspections_status_submitted');
        });

        Schema::table('trnks_transfer_requests', function (Blueprint $table) {
            $table->index(['status', 'machine_id'], 'idx_transfers_status_machine');
        });

        Schema::table('trnks_activity_logs', function (Blueprint $table) {
            $table->index(['subject_type', 'subject_id'], 'idx_activity_subject');
            $table->index(['created_at'], 'idx_activity_created_at');
        });
    }

    public function down(): void
    {
        Schema::table('mstrs_machines', function (Blueprint $table) {
            $table->dropIndex('idx_machines_active_branch_loc');
            $table->dropIndex('idx_machines_active_dept');
            $table->dropIndex('idx_machines_name_code');
        });

        Schema::table('trnks_inspections', function (Blueprint $table) {
            $table->dropIndex('idx_inspections_date_period_status');
            $table->dropIndex('idx_inspections_status_submitted');
        });

        Schema::table('trnks_transfer_requests', function (Blueprint $table) {
            $table->dropIndex('idx_transfers_status_machine');
        });

        Schema::table('trnks_activity_logs', function (Blueprint $table) {
            $table->dropIndex('idx_activity_subject');
            $table->dropIndex('idx_activity_created_at');
        });
    }
};
