<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Pivot Multi-Lokasi per User (1 user dapat memegang banyak area/lokasi)
        if (! Schema::hasTable('mstrs_user_locations')) {
            Schema::create('mstrs_user_locations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('mstrs_users')->cascadeOnDelete();
                $table->foreignId('location_id')->constrained('mstrs_locations')->cascadeOnDelete();
                $table->boolean('is_primary')->default(false);
                $table->timestamps();

                $table->unique(['user_id', 'location_id'], 'mstrs_user_locations_uq');
                $table->index(['location_id', 'user_id'], 'mstrs_user_locations_loc_user_idx');
            });
        }

        // 2. Backfill lokasi eksisting dari mstrs_users.location_id -> mstrs_user_locations
        if (Schema::hasColumn('mstrs_users', 'location_id')) {
            $now = now();
            $users = DB::table('mstrs_users')
                ->whereNotNull('location_id')
                ->get(['id', 'location_id']);

            foreach ($users as $u) {
                DB::table('mstrs_user_locations')->insertOrIgnore([
                    'user_id' => $u->id,
                    'location_id' => $u->location_id,
                    'is_primary' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 3. Tambahkan kolom lokasi & pemilik lokasi historis pada trnks_inspections
        if (Schema::hasTable('trnks_inspections')) {
            Schema::table('trnks_inspections', function (Blueprint $table) {
                if (! Schema::hasColumn('trnks_inspections', 'location_id')) {
                    $table->foreignId('location_id')->nullable()->after('machine_id')
                        ->constrained('mstrs_locations')->restrictOnDelete();
                    $table->index(['location_id', 'inspection_date'], 'trnks_insp_loc_date_idx');
                }
                if (! Schema::hasColumn('trnks_inspections', 'owner_location_id')) {
                    $table->foreignId('owner_location_id')->nullable()->after('location_id')
                        ->constrained('mstrs_locations')->restrictOnDelete();
                    $table->index(['owner_location_id', 'inspection_date'], 'trnks_insp_owner_loc_date_idx');
                }
            });

            // Backfill lokasi historis dari mstrs_machines
            $machineLocs = DB::table('mstrs_machines')->pluck('location_id', 'id');
            $inspections = DB::table('trnks_inspections')
                ->where(function ($q) {
                    $q->whereNull('location_id')->orWhereNull('owner_location_id');
                })
                ->get(['id', 'machine_id', 'location_id', 'owner_location_id']);

            foreach ($inspections as $insp) {
                $mLoc = $machineLocs[$insp->machine_id] ?? null;
                if ($mLoc) {
                    DB::table('trnks_inspections')->where('id', $insp->id)->update([
                        'location_id' => $insp->location_id ?? $mLoc,
                        'owner_location_id' => $insp->owner_location_id ?? $mLoc,
                    ]);
                }
            }
        }

        // 4. Backfill from_location_id historis pada trnks_transfer_requests
        if (Schema::hasTable('trnks_transfer_requests') && Schema::hasColumn('trnks_transfer_requests', 'from_location_id')) {
            $machineLocs = DB::table('mstrs_machines')->pluck('location_id', 'id');
            $transfers = DB::table('trnks_transfer_requests')
                ->whereNull('from_location_id')
                ->get(['id', 'machine_id']);

            foreach ($transfers as $tr) {
                $mLoc = $machineLocs[$tr->machine_id] ?? null;
                if ($mLoc) {
                    DB::table('trnks_transfer_requests')->where('id', $tr->id)->update([
                        'from_location_id' => $mLoc,
                    ]);
                }
            }
        }

        // 5. Jadikan kolom legacy department_id menjadi nullable (pertahankan tabel mstrs_departments & data lama)
        $this->makeLegacyDepartmentColumnsNullable();
    }

    public function down(): void
    {
        if (Schema::hasTable('trnks_inspections')) {
            Schema::table('trnks_inspections', function (Blueprint $table) {
                if (Schema::hasColumn('trnks_inspections', 'owner_location_id')) {
                    $table->dropConstrainedForeignId('owner_location_id');
                }
                if (Schema::hasColumn('trnks_inspections', 'location_id')) {
                    $table->dropConstrainedForeignId('location_id');
                }
            });
        }

        Schema::dropIfExists('mstrs_user_locations');
    }

    private function makeLegacyDepartmentColumnsNullable(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $this->rebuildSqliteTableNullable('mstrs_machines', ['department_id']);
            $this->rebuildSqliteTableNullable('trnks_inspections', ['department_id', 'owner_department_id']);
            $this->rebuildSqliteTableNullable('trnks_transfer_requests', ['from_department_id', 'to_department_id']);

            return;
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            if (Schema::hasColumn('mstrs_machines', 'department_id')) {
                DB::statement('ALTER TABLE `mstrs_machines` MODIFY `department_id` BIGINT UNSIGNED NULL');
            }
            if (Schema::hasColumn('trnks_inspections', 'department_id') && Schema::hasColumn('trnks_inspections', 'owner_department_id')) {
                DB::statement('ALTER TABLE `trnks_inspections` MODIFY `department_id` BIGINT UNSIGNED NULL, MODIFY `owner_department_id` BIGINT UNSIGNED NULL');
            }
            if (Schema::hasColumn('trnks_transfer_requests', 'from_department_id') && Schema::hasColumn('trnks_transfer_requests', 'to_department_id')) {
                DB::statement('ALTER TABLE `trnks_transfer_requests` MODIFY `from_department_id` BIGINT UNSIGNED NULL, MODIFY `to_department_id` BIGINT UNSIGNED NULL');
            }

            return;
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE mstrs_machines ALTER COLUMN department_id DROP NOT NULL');
            DB::statement('ALTER TABLE trnks_inspections ALTER COLUMN department_id DROP NOT NULL');
            DB::statement('ALTER TABLE trnks_inspections ALTER COLUMN owner_department_id DROP NOT NULL');
            DB::statement('ALTER TABLE trnks_transfer_requests ALTER COLUMN from_department_id DROP NOT NULL');
            DB::statement('ALTER TABLE trnks_transfer_requests ALTER COLUMN to_department_id DROP NOT NULL');
        }
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function rebuildSqliteTableNullable(string $table, array $columns): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $tableSql = DB::table('sqlite_master')
            ->where('type', 'table')
            ->where('name', $table)
            ->value('sql');

        if (! $tableSql) {
            return;
        }

        $indexes = DB::table('sqlite_master')
            ->where('type', 'index')
            ->where('tbl_name', $table)
            ->whereNotNull('sql')
            ->pluck('sql')
            ->all();

        $tmpTable = "{$table}__tmp";
        $rebuiltSql = preg_replace(
            '/CREATE TABLE\s+["`]?'.preg_quote($table, '/').'["`]?/i',
            'CREATE TABLE "'.$tmpTable.'"',
            $tableSql,
            1
        );

        foreach ($columns as $col) {
            $rebuiltSql = preg_replace(
                '/([`"]?'.preg_quote($col, '/').'[`"]?\s+(?:integer|bigint)(?:\(\d+\))?)\s+not\s+null/i',
                '$1',
                $rebuiltSql
            );
        }

        DB::statement('PRAGMA foreign_keys = OFF');
        DB::statement('PRAGMA legacy_alter_table = ON');
        try {
            DB::statement($rebuiltSql);
            DB::statement("INSERT INTO \"{$tmpTable}\" SELECT * FROM \"{$table}\"");
            DB::statement("DROP TABLE \"{$table}\"");
            DB::statement("ALTER TABLE \"{$tmpTable}\" RENAME TO \"{$table}\"");

            foreach ($indexes as $indexSql) {
                DB::statement($indexSql);
            }
        } finally {
            DB::statement('PRAGMA legacy_alter_table = OFF');
            DB::statement('PRAGMA foreign_keys = ON');
        }
    }
};
