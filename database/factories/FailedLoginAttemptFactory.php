<?php

namespace Database\Factories;

use App\Models\FailedLoginAttempt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FailedLoginAttempt>
 */
class FailedLoginAttemptFactory extends Factory
{
    protected $model = FailedLoginAttempt::class;

    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'ip_address' => '192.168.1.' . mt_rand(1, 254),
            'user_agent' => 'Mozilla/5.0 (Test Browser)',
            'reason' => 'invalid_credentials',
            'attempted_at' => now()->subHours(mt_rand(1, 48)),
        ];
    }
}
