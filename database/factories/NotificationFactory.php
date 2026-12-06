<?php

namespace Database\Factories;

use App\Models\Notification;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notification>
 */
class NotificationFactory extends Factory
{
    protected $model = Notification::class;

    public function definition(): array
    {
        return [
            'type' => 'App\Notifications\TestNotification',
            'data' => [
                'title' => fake()->sentence(),
                'body' => fake()->sentence(),
            ],
            'read_at' => null,
        ];
    }
}
