<?php

namespace App\Services;

use App\Company\CompanyContext;
use App\Events\VehicleAssigned;
use App\Models\Vehicle;
use App\Repositories\VehicleRepository;
use Illuminate\Support\Facades\Auth;

class VehicleService
{
    public function __construct(
        protected ActivityLogService $activityLogService,
        protected VehicleRepository $vehicleRepository,
        protected CompanyContext $companyContext
    ) {}
    public function getAllVehicles(array $filters = [])
    {
        return $this->vehicleRepository->getAllVehicles($filters);
    }

    public function createVehicle(array $data): Vehicle
    {
        if (array_key_exists('driver_id', $data)) {
            $data['user_id'] = $data['driver_id'];
            unset($data['driver_id']);
        }

        $vehicle = $this->vehicleRepository->createVehicle($data);

        $this->activityLogService->log(
            user: Auth::user(),
            subject: $vehicle,
            event: 'created',
            description: 'Vehicle created successfully.',
            request: request()
        );

        return $vehicle;
    }

    public function getVehicleById(string $id): ?Vehicle
    {
        return $this->vehicleRepository->getVehicleById($id);
    }

    public function updateVehicle(string $id, array $data): bool
    {
        if (array_key_exists('driver_id', $data)) {
            $data['user_id'] = $data['driver_id'];
            unset($data['driver_id']);
        }

        $updated = $this->vehicleRepository->updateVehicle($id, $data);

        if ($updated) {
            $vehicle = $this->vehicleRepository->getVehicleById($id);

            $this->activityLogService->log(
                user: Auth::user(),
                subject: $vehicle,
                event: 'updated',
                description: 'Vehicle updated successfully.',
                request: request()
            );
        }

        return $updated;
    }

    public function deleteVehicle(string $id): bool
    {
        $vehicle = $this->vehicleRepository->getVehicleById($id);
        if (!$vehicle) {
            return false;
        }
        $this->activityLogService->log(user: Auth::user(), subject: $vehicle, event: 'deleted', description: 'Vehicle deleted successfully.', request: request());
        return $this->vehicleRepository->deleteVehicle($id);
    }


    public function assignDriver(string $vehicleId, ?string $driverId)
    {
        $vehicle = $this->vehicleRepository->assignDriver(
            $vehicleId,
            $driverId
        );

        if (!$vehicle) {
            return null;
        }

        if ($driverId !== null) {
            event(new VehicleAssigned($vehicle->driver, $vehicle));

            $event = 'driver_assigned';
            $description = 'Driver assigned to vehicle.';
        } else {
            $event = 'driver_unassigned';
            $description = 'Driver unassigned from vehicle.';
        }

        $this->activityLogService->log(
            user: Auth::user(),
            subject: $vehicle,
            event: $event,
            description: $description,
            request: request()
        );

        return $vehicle;
    }


    public function recordHeartbeatForUser($user): ?Vehicle
    {
        $companyId = $this->companyContext->id();

        $vehicle = Vehicle::where('user_id', $user->id)
            ->where('company_id', $companyId)
            ->first();

        if (!$vehicle) {
            return null;
        }

        $vehicle->recordHeartbeat();

        return $vehicle;
    }

    public function getLiveLocations()
    {
        return $this->vehicleRepository->getLiveLocations();
    }
}
