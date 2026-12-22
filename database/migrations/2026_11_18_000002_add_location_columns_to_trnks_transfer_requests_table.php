<?php

use App\Models\Location;
use App\Models\TransferRequest;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = (new TransferRequest)->getTable();
        $locationsTable = (new Location)->getTable();

        if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'from_location_id')) {
            Schema::table($table, function (Blueprint $t) use ($locationsTable) {
                $t->unsignedBigInteger('from_location_id')->nullable()->after('to_department_id');
                $t->unsignedBigInteger('to_location_id')->nullable()->after('from_location_id');

                $t->foreign('from_location_id')->references('id')->on($locationsTable)->nullOnDelete();
                $t->foreign('to_location_id')->references('id')->on($locationsTable)->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        $table = (new TransferRequest)->getTable();

        if (Schema::hasTable($table) && Schema::hasColumn($table, 'from_location_id')) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropForeign(['from_location_id']);
                $t->dropForeign(['to_location_id']);
                $t->dropColumn(['from_location_id', 'to_location_id']);
            });
        }
    }
};
