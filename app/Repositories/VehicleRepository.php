<?php

namespace App\Repositories;

use App\Company\CompanyContext;
use App\Models\Vehicle;

class VehicleRepository
{
    public function __construct(protected CompanyContext $companyContext) {}

    public function getAllVehicles(array $filters = [])
    {
        $companyId = $this->companyContext->id();

        $query = Vehicle::with(['driver', 'company'])
            ->where('company_id', $companyId);

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['driver_id'])) {
            $query->where('user_id', $filters['driver_id']);
        }

        return $query->latest()->get();
    }

    public function getVehicleById(string $id): ?Vehicle
    {
        $companyId = $this->companyContext->id();

        return Vehicle::with(['driver', 'company'])
            ->where('company_id', $companyId)
            ->find($id);
    }

    public function createVehicle(array $data): Vehicle
    {
        $companyId = $this->companyContext->id();
        $data['company_id'] = $companyId;

        return Vehicle::create($data);
    }

    public function updateVehicle(string $id, array $data): bool
    {
        $companyId = $this->companyContext->id();
        $vehicle = Vehicle::where('company_id', $companyId)
            ->find($id);
        if (!$vehicle) {
            return false;
        }
        return $vehicle->update($data);
    }

    public function deleteVehicle(string $id): bool
    {
        $companyId = $this->companyContext->id();
        $vehicle = Vehicle::where('company_id', $companyId)
            ->find($id);
        if (!$vehicle) {
            return false;
        }
        return $vehicle->delete();
    }

    public function assignDriver(
        string $vehicleId,
        ?string $driverId
    ): ?Vehicle {
        $companyId = $this->companyContext->id();
        $vehicle = Vehicle::where('company_id', $companyId)
            ->find($vehicleId);

        if (!$vehicle) {
            return null;
        }

        // إذا تم تعيين سائق، التحقق من أنه ينتمي لنفس الشركة
        if ($driverId !== null) {
            $driverExists = \App\Models\User::where('id', $driverId)
                ->where('company_id', $companyId)
                ->where('role', 'driver')
                ->exists();

            if (!$driverExists) {
                return null;
            }
        }

        $vehicle->user_id = $driverId;
        $vehicle->save();

        return $vehicle->load('driver');
    }

    public function getLiveLocations()
    {
        $companyId = $this->companyContext->id();

        return Vehicle::with(['driver', 'latestLocation'])
            ->where('company_id', $companyId)
            ->where('status', 'active')
            ->get();
    }
}
