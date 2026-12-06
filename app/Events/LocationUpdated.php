<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LocationUpdated implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    public string $locationId;
    public string $sessionId;
    public string $companyId;
    public string $driverId;
    public string $vehicleId;
    public float $latitude;
    public float $longitude;
    public ?float $accuracy;
    public ?float $speed;
    public ?float $heading;
    public string $recordedAt;

    public function __construct(
        string $locationId,
        string $sessionId,
        string $companyId,
        string $driverId,
        string $vehicleId,
        float $latitude,
        float $longitude,
        ?float $accuracy,
        ?float $speed,
        ?float $heading,
        string $recordedAt
    ) {
        $this->locationId = $locationId;
        $this->sessionId = $sessionId;
        $this->companyId = $companyId;
        $this->driverId = $driverId;
        $this->vehicleId = $vehicleId;
        $this->latitude = $latitude;
        $this->longitude = $longitude;
        $this->accuracy = $accuracy;
        $this->speed = $speed;
        $this->heading = $heading;
        $this->recordedAt = $recordedAt;
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('vehicles.' . $this->companyId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'LocationUpdated';
    }

    public function broadcastWith(): array
    {
        return [
            'location_id' => $this->locationId,
            'session_id' => $this->sessionId,
            'company_id' => $this->companyId,
            'driver_id' => $this->driverId,
            'vehicle_id' => $this->vehicleId,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'accuracy' => $this->accuracy,
            'speed' => $this->speed,
            'heading' => $this->heading,
            'recorded_at' => $this->recordedAt,
        ];
    }
}
