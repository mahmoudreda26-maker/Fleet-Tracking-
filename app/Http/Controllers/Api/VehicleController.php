<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\VehicleAssignDriverRequest;
use App\Http\Requests\VehicleIndexRequest;
use App\Http\Requests\VehicleRequest;
use App\Http\Requests\VehicleUpdateRequest;
use App\Http\Resources\VehicleResource;
use App\Services\VehicleService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VehicleController extends Controller
{
    use ApiResponse;

    protected VehicleService $vehicleService;

    public function __construct(VehicleService $vehicleService)
    {
        $this->vehicleService = $vehicleService;
    }


    public function index(VehicleIndexRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $vehicles = $this->vehicleService->getAllVehicles($validated);

        return $this->success(
            VehicleResource::collection($vehicles),
            'Vehicles retrieved successfully.'
        );
    }


    public function store(VehicleRequest $request): JsonResponse
    {

        $vehicle = $this->vehicleService->createVehicle($request->validatedData());
          $vehicle->load('driver', 'company'); // Eager load the driver and company relationships
        return $this->success(
            new VehicleResource($vehicle),
            'Vehicle created successfully.',
            201
        );
    }


    public function show(string $id): JsonResponse
    {
        $vehicle = $this->vehicleService->getVehicleById($id);

        if (!$vehicle) {

            return $this->error('Vehicle not found.', [], 404);
        }

        return $this->success(
            new VehicleResource($vehicle),
            'Vehicle details retrieved.'
        );
    }


    public function update(VehicleUpdateRequest $request, string $id): JsonResponse
    {

        $updated = $this->vehicleService->updateVehicle($id, $request->validatedData());

        if (!$updated) {
            return $this->error('Vehicle not found or update failed.', [], 404);
        }

        $vehicle = $this->vehicleService->getVehicleById($id);
        $vehicle->load('driver', 'company');
        return $this->success(
            new VehicleResource($vehicle),
            'Vehicle updated successfully.'
        );
    }


    public function destroy(string $id): JsonResponse
    {
        $deleted = $this->vehicleService->deleteVehicle($id);

        if (!$deleted) {
            return $this->error('Vehicle not found.', [], 404);
        }

        return $this->success(null, 'Vehicle deleted successfully.');
    }


    public function assignDriver(VehicleAssignDriverRequest $request, string $id): JsonResponse
    {
        $assigned = $this->vehicleService->assignDriver($id, $request->validated('driver_id'));

        if (!$assigned) {
            return $this->error('Vehicle not found.', [], 404);
        }

        $vehicle = $this->vehicleService->getVehicleById($id);

        return $this->success(
            new VehicleResource($vehicle),
            'Driver assigned to vehicle successfully.'
        );
    }


    public function live(): JsonResponse
    {
        $liveVehicles = $this->vehicleService->getLiveLocations();
         $liveVehicles->load('driver', 'company'); // Eager load the driver and company relationships
        return $this->success(
            VehicleResource::collection($liveVehicles),
            'Live locations retrieved successfully.'
        );
    }
}
