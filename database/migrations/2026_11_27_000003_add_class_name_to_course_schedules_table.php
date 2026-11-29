<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 開課班級：校方課表（scheduleCLI.py 的 `c` 欄位）會提供，
 * 用於把同一班、跨多個星期上課的課程辨識為同一筆長期借用。
 * 手動新增與既有資料為 null（重新匯入後會補上）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_schedules', function (Blueprint $table) {
            $table->string('class_name', 50)->nullable()->after('course_name')->comment('開課班級');
        });
    }

    public function down(): void
    {
        Schema::table('course_schedules', function (Blueprint $table) {
            $table->dropColumn('class_name');
        });
    }
};
