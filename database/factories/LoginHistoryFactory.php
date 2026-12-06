<?php

namespace Database\Factories;

use App\Models\LoginHistory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoginHistory>
 */
class LoginHistoryFactory extends Factory
{
    protected $model = LoginHistory::class;

    public function definition(): array
    {
        return [
            'login_at' => now()->subDays(mt_rand(1, 7)),
            'logout_at' => now()->subDays(mt_rand(1, 7))->addHours(2),
            'ip_address' => '192.168.1.' . mt_rand(1, 254),
            'user_agent' => 'Mozilla/5.0 (Test Browser)',
        ];
    }
}
