<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Manager;
use Illuminate\Support\Facades\Hash;

class ManagerSeeder extends Seeder
{
    /**
     * 建立初始管理員帳號。
     *
     * 帳號密碼不寫在程式碼中：由 .env 的 ADMIN_USERNAME／ADMIN_PASSWORD 提供，
     * 未設定時略過（不建立任何帳號）。
     */
    public function run(): void
    {
        $username = trim((string) env('ADMIN_USERNAME', ''));
        $password = (string) env('ADMIN_PASSWORD', '');

        if ($username === '' || $password === '') {
            $this->command?->warn('未設定 ADMIN_USERNAME／ADMIN_PASSWORD，略過建立管理員帳號。');

            return;
        }

        Manager::firstOrCreate(
            ['username' => $username],
            [
                'name' => 'Administrator',
                'password' => Hash::make($password),
            ]
        );
    }
}
