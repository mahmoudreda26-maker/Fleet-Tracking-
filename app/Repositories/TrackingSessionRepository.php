<?php

namespace App\Repositories;

use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Pagination\CursorPaginator;

class TrackingSessionRepository
{
    public function active(User $driver): ?TrackingSession
    {
        return TrackingSession::where('driver_id', $driver->id)
            ->where('status', 'active')
            ->with('company')
            ->latest('started_at')
            ->first();
    }

    public function activeByVehicle(Vehicle $vehicle): ?TrackingSession
    {
        return TrackingSession::where('vehicle_id', $vehicle->id)
            ->where('status', 'active')
            ->with('company')
            ->first();
    }

    public function findByIdAndDriver(string $sessionId, string $driverId): ?TrackingSession
    {
        return TrackingSession::where('id', $sessionId)
            ->where('driver_id', $driverId)
            ->with('company')
            ->first();
    }

    public function findByEndRequestId(string $endRequestId): ?TrackingSession
    {
        return TrackingSession::where('end_request_id', $endRequestId)
            ->with('company')
            ->first();
    }

    public function start(User $driver, Vehicle $vehicle, ?string $trackingInstanceId = null, ?string $instanceSecret = null): TrackingSession
    {
        return TrackingSession::create([
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
            'tracking_instance_id' => $trackingInstanceId,
            'instance_secret' => $instanceSecret,
            'started_at' => now(),
            'status' => 'active',
        ]);
    }

    public function end(TrackingSession $session, ?string $endedAt = null, ?string $endRequestId = null): ?TrackingSession
    {
        $session->update([
            'ended_at' => $endedAt ?? now(),
            'end_request_id' => $endRequestId,
            'end_notification_sent' => false,
            'status' => 'completed',
        ]);
        return $session->fresh()->load('company');
    }

    public function getAll(int $perPage = 50, ?string $cursor = null, array $filters = []): CursorPaginator
    {
        $query = TrackingSession::with(['driver', 'vehicle', 'company']);

        if (!empty($filters['from'])) {
            $query->where('started_at', '>=', $filters['from']);
        }
        if (!empty($filters['to'])) {
            $query->where('started_at', '<=', $filters['to']);
        }
        if (!empty($filters['driver_id'])) {
            $query->where('driver_id', $filters['driver_id']);
        }
        if (!empty($filters['vehicle_id'])) {
            $query->where('vehicle_id', $filters['vehicle_id']);
        }
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query
            ->orderBy('started_at', 'desc')
            ->orderBy('id', 'desc')
            ->cursorPaginate($perPage, ['*'], 'cursor', $cursor);
    }

    public function getLocations(
        TrackingSession $session,
        int $limit = 100,
        ?string $cursor = null
    ): CursorPaginator {
        return $session->locations()
            ->with('company')
            ->orderBy('recorded_at', 'asc')
            ->orderBy('id', 'asc')
            ->cursorPaginate($limit, ['*'], 'cursor', $cursor);
    }

    public function findSessionForLocation(string $driverId, string $recordedAt): ?TrackingSession
    {
        return TrackingSession::query()
            ->where('driver_id', $driverId)
            ->where('started_at', '<=', $recordedAt)
            ->where(function ($query) use ($recordedAt) {
                $query->whereNull('ended_at')
                    ->orWhere('ended_at', '>=', $recordedAt);
            })
            ->first();
    }
}
