<?php

namespace Database\Factories;

use App\Models\TrackingSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrackingSession>
 */
class TrackingSessionFactory extends Factory
{
    protected $model = TrackingSession::class;

    public function definition(): array
    {
        return [
            'started_at' => now(),
            'ended_at' => null,
            'status' => 'active',
        ];
    }
}
