<?php

namespace Database\Seeders;

use App\Models\FailedLoginAttempt;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class FailedLoginAttemptSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $emails = [
            'wrong.manager@test.com',
            'wrong.driver@test.com',
            'nonexistent@test.com',
        ];

        foreach ($emails as $email) {
            // التحقق من وجود محاولة فاشلة لهذا الإيميل مسبقاً
            $existingCount = FailedLoginAttempt::where('email', $email)
                ->count();

            if ($existingCount > 0) {
                continue;
            }

            FailedLoginAttempt::create([
                'email' => $email,
                'ip_address' => '192.168.1.' . mt_rand(1, 254),
                'user_agent' => 'Mozilla/5.0 (Test Browser)',
                'reason' => 'invalid_credentials',
                'attempted_at' => now()->subHours(mt_rand(1, 48)),
            ]);
        }
    }
}
