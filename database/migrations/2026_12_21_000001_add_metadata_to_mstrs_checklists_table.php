<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mstrs_checklists', function (Blueprint $t) {
            if (! Schema::hasColumn('mstrs_checklists', 'document_code')) {
                $t->string('document_code', 120)->nullable()->default('MTC-Fo-001, Ver 1.3 / 14-01-2014 (1/1)')->after('name');
            }
            if (! Schema::hasColumn('mstrs_checklists', 'description')) {
                $t->text('description')->nullable()->after('document_code');
            }
        });
    }

    public function down(): void
    {
        Schema::table('mstrs_checklists', function (Blueprint $t) {
            foreach (['description', 'document_code'] as $column) {
                if (Schema::hasColumn('mstrs_checklists', $column)) {
                    $t->dropColumn($column);
                }
            }
        });
    }
};
