<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('manual_reports', 'custom_category')) {
            Schema::table('manual_reports', function (Blueprint $table) {
                $table->string('custom_category', 100)->nullable()->after('category');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('manual_reports', 'custom_category')) {
            Schema::table('manual_reports', function (Blueprint $table) {
                $table->dropColumn('custom_category');
            });
        }
    }
};
