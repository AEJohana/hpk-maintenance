<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mstrs_users')) {
            return;
        }

        if (! Schema::hasColumn('mstrs_users', 'username')) {
            Schema::table('mstrs_users', function (Blueprint $table) {
                $table->string('username', 100)->nullable()->after('name');
            });
        }

        $this->backfillUsernames();

        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $this->rebuildSqliteUsersTable();

            return;
        }

        if (! $this->indexExists('mstrs_users', 'mstrs_users_username_unique')) {
            Schema::table('mstrs_users', function (Blueprint $table) {
                $table->unique('username', 'mstrs_users_username_unique');
            });
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE `mstrs_users` MODIFY `username` VARCHAR(100) NOT NULL');
            DB::statement('ALTER TABLE `mstrs_users` MODIFY `email` VARCHAR(255) NULL');
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE mstrs_users ALTER COLUMN username SET NOT NULL');
            DB::statement('ALTER TABLE mstrs_users ALTER COLUMN email DROP NOT NULL');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('mstrs_users') || ! Schema::hasColumn('mstrs_users', 'username')) {
            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS "mstrs_users_username_unique"');
            Schema::table('mstrs_users', function (Blueprint $table) {
                $table->dropColumn('username');
            });

            return;
        }

        if ($this->indexExists('mstrs_users', 'mstrs_users_username_unique')) {
            Schema::table('mstrs_users', function (Blueprint $table) {
                $table->dropUnique('mstrs_users_username_unique');
            });
        }

        Schema::table('mstrs_users', function (Blueprint $table) {
            $table->dropColumn('username');
        });
    }

    private function backfillUsernames(): void
    {
        $used = DB::table('mstrs_users')
            ->whereNotNull('username')
            ->where('username', '!=', '')
            ->pluck('username')
            ->map(fn ($value) => mb_strtolower(trim((string) $value)))
            ->flip()
            ->all();

        $rows = DB::table('mstrs_users')
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'username']);

        foreach ($rows as $row) {
            if (! empty($row->username)) {
                $normalized = mb_strtolower(trim((string) $row->username));
                if ($normalized !== $row->username) {
                    DB::table('mstrs_users')->where('id', $row->id)->update(['username' => $normalized]);
                }

                continue;
            }

            $seed = ! empty($row->email)
                ? Str::before((string) $row->email, '@')
                : (string) ($row->name ?? '');

            $base = mb_strtolower($seed);
            $base = preg_replace('/[^a-z0-9._-]+/', '.', $base) ?? '';
            $base = trim($base, '._-');
            if ($base === '') {
                $base = 'user'.$row->id;
            }
            $base = substr($base, 0, 90);

            $candidate = $base;
            $suffix = 2;
            while (isset($used[$candidate])) {
                $candidate = substr($base, 0, 90).'_'.$suffix;
                $suffix++;
            }

            $used[$candidate] = true;
            DB::table('mstrs_users')->where('id', $row->id)->update(['username' => $candidate]);
        }
    }

    private function rebuildSqliteUsersTable(): void
    {
        $tableSql = DB::table('sqlite_master')
            ->where('type', 'table')
            ->where('name', 'mstrs_users')
            ->value('sql');

        if (! $tableSql) {
            return;
        }

        $indexes = DB::table('sqlite_master')
            ->where('type', 'index')
            ->where('tbl_name', 'mstrs_users')
            ->whereNotNull('sql')
            ->pluck('sql')
            ->all();

        $rebuiltSql = preg_replace(
            '/CREATE TABLE\s+["`]?mstrs_users["`]?/i',
            'CREATE TABLE "mstrs_users__tmp"',
            $tableSql,
            1
        );

        // Allow email to be nullable on SQLite
        $rebuiltSql = preg_replace(
            '/("email"\s+varchar(?:\(\d+\))?)\s+not\s+null/i',
            '$1',
            $rebuiltSql
        );

        // Enforce username NOT NULL on SQLite
        $rebuiltSql = preg_replace(
            '/("username"\s+varchar(?:\(\d+\))?)(?!\s+not\s+null)/i',
            '$1 not null',
            $rebuiltSql,
            1
        );

        DB::statement('PRAGMA foreign_keys = OFF');
        DB::statement('PRAGMA legacy_alter_table = ON');
        try {
            DB::statement($rebuiltSql);
            DB::statement('INSERT INTO "mstrs_users__tmp" SELECT * FROM "mstrs_users"');
            DB::statement('DROP TABLE "mstrs_users"');
            DB::statement('ALTER TABLE "mstrs_users__tmp" RENAME TO "mstrs_users"');

            $hasUsernameUnique = false;
            foreach ($indexes as $indexSql) {
                if (stripos($indexSql, 'mstrs_users_username_unique') !== false) {
                    $hasUsernameUnique = true;
                }
                DB::statement($indexSql);
            }
            if (! $hasUsernameUnique) {
                DB::statement('CREATE UNIQUE INDEX "mstrs_users_username_unique" ON "mstrs_users" ("username")');
            }
        } finally {
            DB::statement('PRAGMA legacy_alter_table = OFF');
            DB::statement('PRAGMA foreign_keys = ON');
        }
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            return DB::selectOne('SHOW INDEX FROM `'.$table.'` WHERE Key_name = ?', [$indexName]) !== null;
        }
        if ($driver === 'pgsql') {
            return DB::selectOne('SELECT 1 FROM pg_indexes WHERE tablename = ? AND indexname = ?', [$table, $indexName]) !== null;
        }

        return false;
    }
};
