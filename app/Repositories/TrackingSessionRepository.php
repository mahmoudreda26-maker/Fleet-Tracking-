<?php

namespace App\Repositories;

use App\Company\CompanyContext;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Pagination\CursorPaginator;

class TrackingSessionRepository
{
    public function __construct(protected CompanyContext $companyContext) {}

    public function active(User $driver): ?TrackingSession
    {
        $companyId = $this->companyContext->id();

        return TrackingSession::where('driver_id', $driver->id)
            ->where('company_id', $companyId)
            ->where('status', 'active')
            ->with('company')
            ->latest('started_at')
            ->first();
    }

    public function activeByVehicle(Vehicle $vehicle): ?TrackingSession
    {
        $companyId = $this->companyContext->id();

        return TrackingSession::where('vehicle_id', $vehicle->id)
            ->where('company_id', $companyId)
            ->where('status', 'active')
            ->with('company')
            ->first();
    }

    public function findByIdAndDriver(string $sessionId, string $driverId): ?TrackingSession
    {
        $companyId = $this->companyContext->id();

        return TrackingSession::where('id', $sessionId)
            ->where('driver_id', $driverId)
            ->where('company_id', $companyId)
            ->with('company')
            ->first();
    }

    public function findByEndRequestId(string $endRequestId): ?TrackingSession
    {
        $companyId = $this->companyContext->id();

        return TrackingSession::where('end_request_id', $endRequestId)
            ->where('company_id', $companyId)
            ->with('company')
            ->first();
    }

    public function start(User $driver, Vehicle $vehicle, ?string $trackingInstanceId = null, ?string $instanceSecret = null): TrackingSession
    {
        $companyId = $this->companyContext->id();

        return TrackingSession::create([
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
            'company_id' => $companyId,
            'tracking_instance_id' => $trackingInstanceId,
            'instance_secret' => $instanceSecret,
            'started_at' => now(),
            'status' => 'active',
        ]);
    }

    public function end(TrackingSession $session, ?string $endedAt = null, ?string $endRequestId = null): ?TrackingSession
    {
        $companyId = $this->companyContext->id();

        // التحقق من أن الجلسة تعود للشركة الحالية قبل إنهائها
        if ((string) $session->company_id !== (string) $companyId) {
            return null;
        }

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
        $companyId = $this->companyContext->id();

        $query = TrackingSession::with(['driver', 'vehicle', 'company'])
            ->where('company_id', $companyId);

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
        $companyId = $this->companyContext->id();

        // التحقق من أن الجلسة تعود للشركة الحالية
        if ((string) $session->company_id !== (string) $companyId) {
            return collect([])->cursorPaginate($limit);
        }

        return $session->locations()
            ->with('company')
            ->orderBy('recorded_at', 'asc')
            ->orderBy('id', 'asc')
            ->cursorPaginate($limit, ['*'], 'cursor', $cursor);
    }

    public function findSessionForLocation(string $driverId, string $recordedAt): ?TrackingSession
    {
        $companyId = $this->companyContext->id();

        return TrackingSession::query()
            ->where('driver_id', $driverId)
            ->where('company_id', $companyId)
            ->where('started_at', '<=', $recordedAt)
            ->where(function ($query) use ($recordedAt) {
                $query->whereNull('ended_at')
                    ->orWhere('ended_at', '>=', $recordedAt);
            })
            ->first();
    }
}
