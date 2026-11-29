<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 長期借用（課表匯入、手動新增）與學期脫鉤：
 * 課表只涵蓋上課週，學期可能較長，兩者不是同一份資訊。
 * 之後課程的生效期間只看自身的 start_date / end_date；學期只用於黑名單與數據統計。
 *
 * 1. 尚未填起訖日的課程，以原本所屬學期的起訖日補上（保留現有的生效範圍）
 * 2. 移除 semester_id（同時移除「刪除學期會連帶刪除課表」的串聯刪除）
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('course_schedules', 'semester_id')) {
            return;
        }

        $semesters = DB::table('semesters')->get(['id', 'start_date', 'end_date'])->keyBy('id');

        DB::table('course_schedules')
            ->where(fn ($query) => $query->whereNull('start_date')->orWhereNull('end_date'))
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($semesters): void {
                foreach ($rows as $row) {
                    $semester = $semesters->get($row->semester_id);
                    if (! $semester) {
                        continue;
                    }

                    DB::table('course_schedules')->where('id', $row->id)->update([
                        'start_date' => $row->start_date ?? $semester->start_date,
                        'end_date' => $row->end_date ?? $semester->end_date,
                    ]);
                }
            });

        Schema::table('course_schedules', function (Blueprint $table) {
            $table->dropForeign(['semester_id']);
            $table->dropColumn('semester_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('course_schedules', 'semester_id')) {
            return;
        }

        Schema::table('course_schedules', function (Blueprint $table) {
            $table->foreignId('semester_id')->nullable()->after('id')->constrained()->nullOnDelete()->comment('學期ID');
        });

        // 依開始日回推所屬學期（盡力還原）
        foreach (DB::table('semesters')->get(['id', 'start_date', 'end_date']) as $semester) {
            DB::table('course_schedules')
                ->whereNull('semester_id')
                ->whereBetween('start_date', [$semester->start_date, $semester->end_date])
                ->update(['semester_id' => $semester->id]);
        }
    }
};
