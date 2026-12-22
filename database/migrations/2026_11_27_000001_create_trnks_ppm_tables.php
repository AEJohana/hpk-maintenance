<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trnks_repair_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('mstrs_branches')->restrictOnDelete();

            // Nomor P/P (auto-generate saat diterima Maintenance) & Status Workflow
            $table->string('pp_number', 60)->nullable()->unique();
            $table->unsignedInteger('pp_sequence')->nullable();
            $table->unsignedSmallInteger('pp_year')->nullable();
            $table->unsignedTinyInteger('pp_month')->nullable();
            $table->string('status', 40)->default('waiting_function_head')->index();

            // Section 1: Pemohon
            $table->foreignId('department_id')->nullable()->constrained('mstrs_departments')->restrictOnDelete();
            $table->string('section_name', 150);
            $table->foreignId('location_id')->nullable()->constrained('mstrs_locations')->restrictOnDelete();
            $table->string('sub_section_name', 150)->nullable();
            $table->foreignId('machine_id')->nullable()->constrained('mstrs_machines')->restrictOnDelete();
            $table->string('machine_name', 150);
            $table->string('machine_code', 100);
            $table->dateTime('broken_at');
            $table->string('urgency', 20)->default('normal')->index();
            $table->text('damage_description');

            // TTD 1: Dibuat Oleh (Pemohon)
            $table->foreignId('requested_by')->constrained('mstrs_users')->restrictOnDelete();
            $table->string('requested_by_name', 120);
            $table->string('requested_by_position', 120)->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->string('requested_signature_path', 255)->nullable();

            // TTD 2: Diketahui Oleh (Kepala Fungsi)
            $table->foreignId('known_by')->nullable()->constrained('mstrs_users')->restrictOnDelete();
            $table->string('known_by_name', 120)->nullable();
            $table->string('known_by_position', 120)->nullable();
            $table->timestamp('known_at')->nullable();
            $table->string('known_signature_path', 255)->nullable();
            $table->text('rejection_reason')->nullable();

            // Section 2: Maintenance
            $table->dateTime('received_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('mstrs_users')->restrictOnDelete();
            $table->string('received_by_name', 120)->nullable();
            $table->string('received_by_position', 120)->nullable();
            $table->timestamp('received_signed_at')->nullable();
            $table->string('received_signature_path', 255)->nullable();
            $table->text('repair_action')->nullable();

            // Section 3A: Serah Terima — Dari Maintenance
            $table->dateTime('finished_at')->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('mstrs_users')->restrictOnDelete();
            $table->string('reported_by_name', 120)->nullable();
            $table->string('reported_by_position', 120)->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->string('reported_signature_path', 255)->nullable();

            // 2 Pertimbangan Kerusakan (Yes / No + Penjelasan)
            $table->boolean('add_to_checklist')->nullable();
            $table->text('add_to_checklist_note')->nullable();
            $table->boolean('provide_sparepart')->nullable();
            $table->text('provide_sparepart_note')->nullable();

            // TTD 5: Disetujui Oleh (Kepala Maintenance)
            $table->foreignId('approved_by')->nullable()->constrained('mstrs_users')->restrictOnDelete();
            $table->string('approved_by_name', 120)->nullable();
            $table->string('approved_by_position', 120)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('approved_signature_path', 255)->nullable();

            // Section 3B: Serah Terima — Dari Pemohon
            $table->dateTime('handover_received_at')->nullable();
            $table->foreignId('handover_by')->nullable()->constrained('mstrs_users')->restrictOnDelete();
            $table->string('handover_by_name', 120)->nullable();
            $table->string('handover_by_position', 120)->nullable();
            $table->timestamp('handover_signed_at')->nullable();
            $table->string('handover_signature_path', 255)->nullable();
            $table->text('handover_notes')->nullable();

            $table->timestamps();

            $table->index(['branch_id', 'pp_year', 'pp_month', 'pp_sequence'], 'trnks_ppm_seq_idx');
        });

        Schema::create('trnks_repair_request_technicians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_request_id')->constrained('trnks_repair_requests')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('mstrs_users')->nullOnDelete();
            $table->string('technician_name', 120);
            $table->string('role_note', 100)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('trnks_repair_request_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_request_id')->constrained('trnks_repair_requests')->cascadeOnDelete();
            $table->foreignId('component_id')->nullable()->constrained('mstrs_components')->nullOnDelete();
            $table->string('part_name', 150);
            $table->string('specification', 150)->nullable();
            $table->decimal('quantity', 10, 2)->default(1);
            $table->string('unit', 40)->default('pcs');
            $table->string('notes', 255)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trnks_repair_request_parts');
        Schema::dropIfExists('trnks_repair_request_technicians');
        Schema::dropIfExists('trnks_repair_requests');
    }
};
