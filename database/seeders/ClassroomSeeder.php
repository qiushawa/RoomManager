<?php

namespace Database\Seeders;

use App\Models\Classroom;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ClassroomSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 可重複執行：已存在的教室（依代碼，含已刪除）不重建、不覆蓋
        $classrooms = [
            ['code' => 'BGC0305', 'name' => '嵌入式系統軟體設計實驗室', 'is_active' => true],
            ['code' => 'BGC0402', 'name' => '會議室', 'is_active' => true],
            ['code' => 'BGC0501', 'name' => '基本電學與證照實驗室', 'is_active' => true],
            ['code' => 'BGC0508', 'name' => '研討室', 'is_active' => true],
            ['code' => 'BGC0513', 'name' => '生物資訊實驗室', 'is_active' => true],
            ['code' => 'BGC0601', 'name' => 'IC設計實驗室', 'is_active' => true],
            ['code' => 'BGC0614', 'name' => '數位學習實驗室', 'is_active' => true],
            ['code' => 'BCB0303', 'name' => '資工科普通教室', 'is_active' => true],
            ['code'=>  'BCB0305', 'name' => '數位邏輯實驗室', 'is_active' => true],
            ['code' => 'BRA0102', 'name' => '人工智慧創新實驗室', 'is_active' => true],
            ['code' => 'BRA0201', 'name' => '智慧運算與資訊安全實驗室', 'is_active' => true]
        ];

        foreach ($classrooms as $classroom) {
            Classroom::withTrashed()->firstOrCreate(['code' => $classroom['code']], $classroom);
        }
    }
}
