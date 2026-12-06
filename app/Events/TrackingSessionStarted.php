<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TrackingSessionStarted implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public string $trackingSessionId;
    public string $companyId;
    public string $driverId;
    public string $vehicleId;
    public string $status;
    public string $startedAt;

    public function __construct(
        string $trackingSessionId,
        string $companyId,
        string $driverId,
        string $vehicleId,
        string $status,
        string $startedAt
    ) {
        $this->trackingSessionId = $trackingSessionId;
        $this->companyId = $companyId;
        $this->driverId = $driverId;
        $this->vehicleId = $vehicleId;
        $this->status = $status;
        $this->startedAt = $startedAt;
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('vehicles.' . $this->companyId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'SessionStarted';
    }

    public function broadcastWith(): array
    {
        return [
            'session_id' => $this->trackingSessionId,
            'company_id' => $this->companyId,
            'driver_id' => $this->driverId,
            'vehicle_id' => $this->vehicleId,
            'status' => $this->status,
            'started_at' => $this->startedAt,
        ];
    }
}
