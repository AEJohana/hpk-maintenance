<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trnks_machine_standbys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('mstrs_branches')->cascadeOnDelete();
            $table->foreignId('machine_id')->constrained('mstrs_machines')->cascadeOnDelete();
            $table->date('started_on');
            $table->date('ended_on')->nullable();
            $table->text('reason');
            $table->foreignId('set_by')->nullable()->constrained('mstrs_users')->nullOnDelete();
            $table->foreignId('resumed_by')->nullable()->constrained('mstrs_users')->nullOnDelete();
            $table->timestamp('resumed_at')->nullable();
            $table->text('resume_note')->nullable();
            $table->string('verification_status', 20)->default('pending');
            $table->foreignId('verified_by')->nullable()->constrained('mstrs_users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('verification_note')->nullable();
            $table->timestamps();

            $table->index(['machine_id', 'started_on', 'ended_on'], 'idx_standbys_machine_dates');
            $table->index(['branch_id', 'verification_status'], 'idx_standbys_branch_verif');
        });

        // Backfill active standby records for existing machines already marked "Stand by"
        if (Schema::hasTable('mstrs_machines')) {
            $now = now();
            $today = $now->toDateString();

            $standbyMachines = DB::table('mstrs_machines')
                ->where('active', true)
                ->whereRaw("LOWER(TRIM(COALESCE(machine_status, ''))) IN ('stand by', 'standby')")
                ->select('id', 'branch_id')
                ->get();

            $rows = [];
            foreach ($standbyMachines as $m) {
                if (! $m->branch_id) {
                    continue;
                }
                $rows[] = [
                    'branch_id' => $m->branch_id,
                    'machine_id' => $m->id,
                    'started_on' => $today,
                    'ended_on' => null,
                    'reason' => 'Status awal Stand by dari master data mesin',
                    'set_by' => null,
                    'resumed_by' => null,
                    'resumed_at' => null,
                    'resume_note' => null,
                    'verification_status' => 'verified',
                    'verified_by' => null,
                    'verified_at' => $now,
                    'verification_note' => 'Inisialisasi otomatis dari status master mesin.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 100) as $chunk) {
                DB::table('trnks_machine_standbys')->insert($chunk);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('trnks_machine_standbys');
    }
};
