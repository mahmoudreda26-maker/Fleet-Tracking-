<?php

namespace App\Repositories;

use App\Models\Location;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Pagination\CursorPaginator;

class LocationRepository
{
    public function history(array $data): \Illuminate\Pagination\CursorPaginator
    {
        $query = Location::query()->with('company');

        if (!empty($data['vehicle_id'])) {
            $query->where('vehicle_id', $data['vehicle_id']);
        }
        if (!empty($data['user_id'])) {
            $query->where('user_id', $data['user_id']);
        }
        if (!empty($data['date'])) {
            $query->forDate($data['date']);
        }
        if (!empty($data['from'])) {
            $query->where('recorded_at', '>=', $data['from']);
        }
        if (!empty($data['to'])) {
            $query->where('recorded_at', '<=', $data['to']);
        }
        if (!empty($data['session_id'])) {
            $query->where('tracking_session_id', $data['session_id']);
        }
        

        $query->orderBy('recorded_at', 'asc')
            ->orderBy('id', 'asc');

        $perPage = (int) ($data['per_page'] ?? 50);

        return $query->cursorPaginate($perPage, ['*'], 'cursor', $data['cursor'] ?? null);
    }

    public function latest(Vehicle $vehicle): ?Location
    {
        return Location::where('vehicle_id', $vehicle->id)
            ->with('company')
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();
    }

    public function latestLocations()
    {
        return Location::query()
            ->whereNotExists(function ($query) {
                $query->selectRaw(1)
                    ->from('locations as newer')
                    ->whereColumn(
                        'newer.vehicle_id',
                        'locations.vehicle_id'
                    )
                    ->where(function ($query) {
                        $query->whereColumn(
                            'newer.recorded_at',
                            '>',
                            'locations.recorded_at'
                        )
                            ->orWhere(function ($query) {
                                $query->whereColumn(
                                    'newer.recorded_at',
                                    '=',
                                    'locations.recorded_at'
                                )
                                    ->whereColumn(
                                        'newer.id',
                                        '>',
                                        'locations.id'
                                    );
                            });
                    });
            })
            ->with('company')
            ->get();
    }

    public function findByClientUuid(string $clientUuid, ?string $companyId = null): ?Location
    {
        $query = Location::where('client_uuid', $clientUuid);

        if ($companyId !== null) {
            $query->where('company_id', $companyId);
        }

        return $query->with('company')->first();
    }

    public function create(array $data): Location
    {
        return Location::create($data);
    }
    public function companyDriverExists(
        string $driverId,
        string $companyId
    ): bool {
        return User::where('id', $driverId)
            ->where('company_id', $companyId)
            ->where('role', 'driver')
            ->exists();
    }

    public function companyVehicleExists(
        string $vehicleId,
        string $companyId
    ): bool {
        return Vehicle::where('id', $vehicleId)
            ->where('company_id', $companyId)
            ->exists();
    }

    public function companySessionExists(
        string $sessionId,
        string $companyId
    ): bool {
        return TrackingSession::where('id', $sessionId)
            ->where('company_id', $companyId)
            ->exists();
    }

    public function driverSessionExists(
        string $sessionId,
        string $driverId,
        string $companyId
    ): bool {
        return TrackingSession::where('id', $sessionId)
            ->where('driver_id', $driverId)
            ->where('company_id', $companyId)
            ->exists();
    }
}
