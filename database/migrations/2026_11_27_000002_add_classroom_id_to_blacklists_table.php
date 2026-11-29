<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 舊版系統的黑名單會記錄「發生問題的教室」，用於統計各教室問題次數與完善率。
 * 新版補回此欄位（選填，舊資料為 null）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blacklists', function (Blueprint $table) {
            $table->foreignId('classroom_id')
                ->nullable()
                ->after('borrower_id')
                ->comment('發生問題的教室')
                ->constrained('classrooms')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('blacklists', function (Blueprint $table) {
            $table->dropConstrainedForeignId('classroom_id');
        });
    }
};
