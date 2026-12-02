<?php

namespace Database\Seeders;

use App\Models\BlacklistReason;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class BlacklistReasonSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 可重複執行：已存在的原因不重建
        foreach (['大門未鎖上', '電源未關閉', '冷氣未關閉', '電燈未關閉', '未維持環境整潔', '設備損壞'] as $reason) {
            BlacklistReason::firstOrCreate(['reason' => $reason]);
        }
    }
}
