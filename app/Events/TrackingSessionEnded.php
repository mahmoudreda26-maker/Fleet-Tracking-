<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TrackingSessionEnded implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public string $trackingSessionId;
    public string $companyId;
    public string $driverId;
    public string $vehicleId;
    public string $status;
    public ?string $startedAt;
    public ?string $endedAt;
    public ?float $totalDistance;

    public function __construct(
        string $trackingSessionId,
        string $companyId,
        string $driverId,
        string $vehicleId,
        string $status,
        ?string $startedAt,
        ?string $endedAt,
        ?float $totalDistance
    ) {
        $this->trackingSessionId = $trackingSessionId;
        $this->companyId = $companyId;
        $this->driverId = $driverId;
        $this->vehicleId = $vehicleId;
        $this->status = $status;
        $this->startedAt = $startedAt;
        $this->endedAt = $endedAt;
        $this->totalDistance = $totalDistance;
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('vehicles.' . $this->companyId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'SessionEnded';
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
            'ended_at' => $this->endedAt,
            'total_distance' => $this->totalDistance,
        ];
    }
}
