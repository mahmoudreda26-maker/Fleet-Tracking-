<?php

namespace App\Repositories;

use App\Models\Location;
use App\Models\Vehicle;
use Illuminate\Pagination\CursorPaginator;

class LocationRepository
{
    public function history(array $data): \Illuminate\Pagination\CursorPaginator
    {
        $query = Location::forVehicle($data['vehicle_id'])
            ->forDate($data['date'])
            ->with('company')
            ->orderBy('recorded_at', 'asc')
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
}
