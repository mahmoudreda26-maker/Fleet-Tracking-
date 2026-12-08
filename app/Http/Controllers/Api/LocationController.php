<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LocationHistoryRequest;
use App\Http\Requests\LocationRequest;
use App\Http\Requests\SyncLocationsRequest;
use App\Http\Resources\LocationResource;
use App\Http\Resources\TrackingResource;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\LocationService;
use App\Services\TrackingService;
use App\Traits\ApiResponse;

class LocationController extends Controller
{
    use ApiResponse;

    public function store(
        LocationRequest $request,
        TrackingService $trackingService
    ) {
        $data = $request->validated();

        // Ensure session_id is passed through even if not in validated (sometimes)
        if (!isset($data['session_id'])) {
            $data['session_id'] = $request->input('session_id');
        }

        $location = $trackingService->updateAndBroadcastLocation(
            $request->user(),
            $data
        );

        $statusCode = $trackingService->wasDuplicate ? 200 : 201;
        $message = $trackingService->wasDuplicate ? 'Location already synced.' : 'Operation successful';

        return $this->success(
            new LocationResource($location),
            $message,
            $statusCode
        );
    }

    public function history(
        LocationHistoryRequest $request,
        LocationService $locationService
    ) {
        $locations = $locationService->history(
            $request->user(),
            $request->validated()
        );

        return $this->cursorPaginated(
            $locations,
            LocationResource::collection(
                collect($locations->items())
            )->resolve($request),
            'Location history retrieved successfully.'
        );
    }

    public function latest(
        Vehicle $vehicle,
        LocationService $locationService
    ) {
        $location = $locationService->latest($vehicle);

        if (!$location) {
            return $this->success(
                null,
                'No location found for this vehicle.'
            );
        }

        return $this->success(
            new TrackingResource($location),
            'Latest location retrieved successfully.'
        );
    }

    public function latestLocations(LocationService $locationService)
    {
        $locations = $locationService->latestLocations();

        return $this->success(
            LocationResource::collection($locations),
            'Latest locations retrieved successfully.'
        );
    }
    public function sync(
        SyncLocationsRequest $request,
        LocationService $locationService
    ) {
        $result = $locationService->syncLocations(
            $request->validated('locations')
        );

        return $this->success(
            $result,
            'Locations synced successfully.'
        );
    }
}
