<?php

namespace App\Repositories;

use App\Company\CompanyContext;
use App\Models\Location;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Pagination\CursorPaginator;

class LocationRepository
{
    public function __construct(
        protected CompanyContext $companyContext
    ) {}

    private function companyId(): string
    {
        $companyId = $this->companyContext->id();

        if ($companyId === null) {
            throw new \RuntimeException(
                'Company context is required.'
            );
        }

        return $companyId;
    }

    public function history(array $data): CursorPaginator
    {
        $companyId = $this->companyId();

        $query = Location::query()
            ->where('company_id', $companyId)
            ->with('company');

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

        return $query
            ->orderBy('recorded_at', 'asc')
            ->orderBy('id', 'asc')
            ->cursorPaginate(
                (int) ($data['per_page'] ?? 50),
                ['*'],
                'cursor',
                $data['cursor'] ?? null
            );
    }

    public function latest(Vehicle $vehicle): ?Location
    {
        $companyId = $this->companyId();

        return Location::query()
            ->where('vehicle_id', $vehicle->id)
            ->where('company_id', $companyId)
            ->with('company')
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();
    }

    public function latestLocations()
    {
        $companyId = $this->companyId();

        return Location::query()
            ->where('company_id', $companyId)
            ->whereNotExists(function ($query) use ($companyId) {
                $query->selectRaw(1)
                    ->from('locations as newer')
                    ->whereColumn(
                        'newer.vehicle_id',
                        'locations.vehicle_id'
                    )
                    ->where('newer.company_id', $companyId)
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

    public function findByClientUuid(string $clientUuid): ?Location
    {
        $companyId = $this->companyId();

        return Location::query()
            ->where('company_id', $companyId)
            ->where('client_uuid', $clientUuid)
            ->with('company')
            ->first();
    }

    public function create(array $data): Location
    {
        $companyId = $this->companyId();

        // Never trust company_id from external input.
        $data['company_id'] = $companyId;

        return Location::create($data);
    }

    public function companyDriverExists(string $driverId): bool
    {
        $companyId = $this->companyId();

        return User::query()
            ->where('id', $driverId)
            ->where('company_id', $companyId)
            ->where('role', 'driver')
            ->exists();
    }

    public function companyVehicleExists(string $vehicleId): bool
    {
        $companyId = $this->companyId();

        return Vehicle::query()
            ->where('id', $vehicleId)
            ->where('company_id', $companyId)
            ->exists();
    }

    public function companySessionExists(string $sessionId): bool
    {
        $companyId = $this->companyId();

        return TrackingSession::query()
            ->where('id', $sessionId)
            ->where('company_id', $companyId)
            ->exists();
    }

    public function driverSessionExists(
        string $sessionId,
        string $driverId
    ): bool {
        $companyId = $this->companyId();

        return TrackingSession::query()
            ->where('id', $sessionId)
            ->where('driver_id', $driverId)
            ->where('company_id', $companyId)
            ->exists();
    }
}
