<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('manual_reports', 'entry_type')) {
            Schema::table('manual_reports', function (Blueprint $table) {
                $table->string('entry_type', 20)->default('income')->after('id');
                $table->index(['region_id', 'entry_type', 'transaction_date'], 'manual_reports_region_type_date_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('manual_reports', 'entry_type')) {
            Schema::table('manual_reports', function (Blueprint $table) {
                $table->dropIndex('manual_reports_region_type_date_idx');
                $table->dropColumn('entry_type');
            });
        }
    }
};
