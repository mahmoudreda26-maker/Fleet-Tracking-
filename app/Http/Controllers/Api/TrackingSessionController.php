<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TrackingSessionIndexRequest;
use App\Http\Requests\TrackingSessionRequest;
use App\Http\Resources\TrackingLocationResource;
use App\Http\Resources\TrackingResource;
use App\Http\Resources\TrackingSessionResource;
use App\Models\TrackingSession;
use App\Services\TrackingSessionService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrackingSessionController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected TrackingSessionService $trackingSessionService
    ) {}

    public function start(
        TrackingSessionRequest $request
    ): JsonResponse {

        $session = $this->trackingSessionService->start(
            $request->user()
        );

        return $this->success(
            new TrackingSessionResource(
                $session->load([
                    'driver',
                    'vehicle',
                ])
            ),
            'Tracking session started successfully.',
            201
        );
    }

    public function end(
        TrackingSessionRequest $request
    ): JsonResponse
    {
        $validated = $request->validated();

        $session = $this->trackingSessionService->end(
            $validated['session_id'] ?? '',
            $request->user(),
            $validated['ended_at'] ?? null,
            $validated['end_request_id'] ?? null,
            $validated['tracking_instance_id'] ?? null,
            $validated['instance_secret'] ?? null
        );

        return $this->success(
            new TrackingSessionResource(
                $session->load([
                    'driver',
                    'vehicle',
                ])
            ),
            'Tracking session ended successfully.'
        );
    }

    public function recover(
        TrackingSessionRequest $request
    ): JsonResponse {
        $validated = $request->validated();

        $session = $this->trackingSessionService->recoverTrackingSession(
            $request->user(),
            $validated['new_tracking_instance_id'],
            $validated['new_instance_secret']
        );

        return $this->success(
            new TrackingSessionResource(
                $session->load([
                    'driver',
                    'vehicle',
                ])
            ),
            'Tracking session recovered successfully.'
        );
    }

    public function active(Request $request): JsonResponse
    {
        $session = $this->trackingSessionService->active(
            $request->user()
        );

        if (!$session) {
            return $this->success(
                null,
                'No active tracking session.'
            );
        }

        return $this->success(
            new TrackingSessionResource(
                $session->load([
                    'driver',
                    'vehicle',
                ])
            ),
            'Active tracking session retrieved successfully.'
        );
    }

    public function index(TrackingSessionIndexRequest $request): JsonResponse
    {
        $perPage = (int) ($request->validated('per_page') ?: 50);
        $cursor = $request->validated('cursor') ?? null;

        $filters = $request->validated();
        unset($filters['per_page'], $filters['cursor']);

        $sessions = $this->trackingSessionService->getAll(
            $perPage,
            $cursor,
            $filters
        );

        return $this->cursorPaginated(
            $sessions,
            TrackingSessionResource::collection(
                collect($sessions->items())
            )->resolve($request),
            'Tracking sessions retrieved successfully.'
        );
    }

    public function locations(
        Request $request,
        TrackingSession $trackingSession
    ): JsonResponse {
        $validated = $request->validate([
            'cursor' => ['nullable', 'string'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $limit = (int) ($validated['limit'] ?? 100);

        $locations = $this->trackingSessionService->getLocations(
            $trackingSession,
            $limit,
            $validated['cursor'] ?? null
        );


        return $this->cursorPaginated(
            $locations,
            TrackingLocationResource::collection(
                collect($locations->items())
            )->resolve($request),
            'Session locations retrieved successfully.'
        );
    }
}
