<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\VehicleService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HeartbeatController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected VehicleService $vehicleService
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $vehicle = $this->vehicleService->recordHeartbeatForUser($request->user());

        if (!$vehicle) {
            return $this->error(
                'No vehicle assigned to this driver.',
                [],
                404
            );
        }

        return $this->success([
            'vehicle_id' => $vehicle->id,
            'last_heartbeat_at' => $vehicle->last_heartbeat_at,
            'is_online' => $vehicle->isOnline(),
        ], 'Heartbeat recorded successfully.');
    }
}
