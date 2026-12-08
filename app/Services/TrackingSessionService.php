<?php

namespace App\Services;

use App\Events\TrackingSessionEnded;
use App\Events\TrackingSessionStarted;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Repositories\TrackingSessionRepository;
use App\Services\ActivityLogService;
use App\Support\ApiErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Database\QueryException;

class TrackingSessionService
{
    public function __construct(
        protected TrackingSessionRepository $trackingSessionRepository,
        protected ActivityLogService $activityLogService
    ) {}

    public function start(User $driver): TrackingSession
    {
        $trackingSession = DB::transaction(function () use ($driver) {

            // Lock driver row first (consistent lock order: driver → vehicle → session)
            $driver = User::whereKey($driver->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Get assigned vehicle (BelongsToCompany global scope ensures company isolation)
            $vehicle = $driver->vehicle;

            if (!$vehicle) {
                throw ApiException::make(
                    ApiErrorCode::NO_ASSIGNED_VEHICLE,
                    'No vehicle is assigned to the current driver.'
                );
            }

            // Lock vehicle row
            $vehicle = Vehicle::whereKey($vehicle->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Check active session for driver
            $activeSession = $this->trackingSessionRepository
                ->active($driver);

            if ($activeSession) {
                throw ApiException::make(
                    ApiErrorCode::DRIVER_ALREADY_TRACKING,
                    'Driver already has an active tracking session.'
                );
            }

            // Check active session for vehicle
            $vehicleInUse = $this->trackingSessionRepository
                ->activeByVehicle($vehicle);

            if ($vehicleInUse) {
                throw ApiException::make(
                    ApiErrorCode::VEHICLE_ALREADY_IN_USE,
                    'Vehicle is already in use by another active session.'
                );
            }

            // Create tracking session with vehicle_id locked in
            $trackingInstanceId = (string) Str::uuid();
            $instanceSecret = Str::random(64);

            return $this->trackingSessionRepository
                ->start($driver, $vehicle, $trackingInstanceId, $instanceSecret);
        });

        event(new TrackingSessionStarted(
            $trackingSession->id,
            $trackingSession->company_id,
            $trackingSession->driver_id,
            $trackingSession->vehicle_id,
            $trackingSession->status,
            $trackingSession->started_at?->toISOString(),
        ));

        return $trackingSession;
    }

    public function end(string $sessionId, User $driver, ?string $endedAt = null, ?string $endRequestId = null, ?string $trackingInstanceId = null, ?string $instanceSecret = null): TrackingSession
    {
        try {
            $trackingSession = DB::transaction(function () use ($sessionId, $driver, $endedAt, $endRequestId, $trackingInstanceId, $instanceSecret) {

                // Step 1: Lock driver row (consistent lock order: driver → vehicle → session)
                $driver = User::whereKey($driver->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Step 2: Load session by id + driver_id (company isolation via global scope)
                $session = TrackingSession::where('id', $sessionId)
                    ->where('driver_id', $driver->id)
                    ->firstOrFail();

                // Step 3: Idempotency - session already completed
                if ($session->status === 'completed') {
                    // Same end_request_id → check ended_at match before returning previous result
                    if ($endRequestId !== null && $session->end_request_id === $endRequestId) {
                        // ended_at must match; different ended_at with same end_request_id is a conflict
                        if ($session->ended_at && $endedAt !== null) {
                            $existingEndedAt = \Carbon\Carbon::parse($session->ended_at)->toISOString();
                            $clientEndedAt = \Carbon\Carbon::parse($endedAt)->toISOString();
                            if ($existingEndedAt !== $clientEndedAt) {
                                throw ApiException::make(
                                    ApiErrorCode::SESSION_NOT_FOUND,
                                    'ended_at لا يتطابق مع الطلب السابق لنفس المعرّف.'
                                );
                            }
                        }
                        return $session->fresh()->load('company');
                    }
                    // Different end_request_id or no end_request_id → conflict
                    throw ApiException::make(
                        ApiErrorCode::SESSION_NOT_FOUND,
                        'Tracking session is already completed.'
                    );
                }

                // Step 4: end_request_id is required for new end requests
                if ($endRequestId === null || trim($endRequestId) === '') {
                    throw ApiException::make(
                        ApiErrorCode::VALIDATION_FAILED,
                        'end_request_id is required.'
                    );
                }

                // Step 5: Check global uniqueness of end_request_id (pre-check for better error)
                $existingSession = TrackingSession::where('end_request_id', $endRequestId)
                    ->first();
                if ($existingSession) {
                    throw ApiException::make(
                        ApiErrorCode::SESSION_NOT_FOUND,
                        'This end_request_id has already been used.'
                    );
                }

                // Step 6: Lock vehicle row (consistent lock order)
                $vehicle = Vehicle::whereKey($session->vehicle_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Step 7: Lock session row with status = 'active'
                $session = TrackingSession::where('id', $sessionId)
                    ->where('driver_id', $driver->id)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->firstOrFail();

                // Step 8: Verify vehicle_id matches session
                if ($session->vehicle_id !== $vehicle->id) {
                    throw ApiException::make(
                        ApiErrorCode::SESSION_NOT_FOUND,
                        'Vehicle and tracking session mismatch.'
                    );
                }

                // Step 9: tracking_instance_id and instance_secret are required
                if ($trackingInstanceId === null || trim($trackingInstanceId) === '') {
                    throw ApiException::make(
                        ApiErrorCode::SESSION_NOT_FOUND,
                        'Tracking instance is required.'
                    );
                }

                if ($instanceSecret === null || trim($instanceSecret) === '') {
                    throw ApiException::make(
                        ApiErrorCode::SESSION_NOT_FOUND,
                        'Instance secret is required.'
                    );
                }

                // Step 10: Session must have valid instance data
                if ($session->tracking_instance_id === null) {
                    throw ApiException::make(
                        ApiErrorCode::SESSION_NOT_FOUND,
                        'Tracking session has no active tracking instance.'
                    );
                }

                // Step 11: Verify tracking_instance_id matches
                if ($session->tracking_instance_id !== $trackingInstanceId) {
                    throw ApiException::make(
                        ApiErrorCode::SESSION_NOT_FOUND,
                        'Tracking instance mismatch.'
                    );
                }

                // Step 12: Verify instance_secret using secure comparison
                if (!$session->verifyInstanceSecret($instanceSecret)) {
                    throw ApiException::make(
                        ApiErrorCode::SESSION_NOT_FOUND,
                        'Invalid instance secret.'
                    );
                }

                // Step 13: Re-check session status after lock
                if ($session->status !== 'active') {
                    throw ApiException::make(
                        ApiErrorCode::SESSION_NOT_FOUND,
                        'Tracking session is not active.'
                    );
                }

                // Step 14: Validate ended_at
                $finalEndedAt = $endedAt ?? now();
                if ($endedAt !== null) {
                    $clientEndedAt = \Carbon\Carbon::parse($endedAt);
                    if ($clientEndedAt->isFuture()) {
                        throw ApiException::make(
                            ApiErrorCode::INVALID_RECORDED_AT,
                            'ended_at لا يمكن أن يكون في المستقبل.'
                        );
                    }
                    if ($clientEndedAt->lessThan($session->started_at)) {
                        throw ApiException::make(
                            ApiErrorCode::INVALID_RECORDED_AT,
                            'ended_at لا يمكن أن يكون قبل started_at.'
                        );
                    }
                    $finalEndedAt = $clientEndedAt;
                }

                // Step 15: End the session
                $endedSession = $this->trackingSessionRepository->end($session, $finalEndedAt, $endRequestId);

                // Step 16: Set vehicle to idle if no other active sessions on this vehicle
                $activeSessionsOnVehicle = TrackingSession::where('vehicle_id', $vehicle->id)
                    ->where('status', 'active')
                    ->where('id', '!=', $session->id)
                    ->first();

                if (!$activeSessionsOnVehicle) {
                    $endedSession->vehicle()->update([
                        'status' => 'idle',
                    ]);
                }

                return $endedSession;
            });

            // Step 17: Fire event AFTER transaction commits (not inside)
            event(new TrackingSessionEnded(
                $trackingSession->id,
                $trackingSession->company_id,
                $trackingSession->driver_id,
                $trackingSession->vehicle_id,
                $trackingSession->status,
                $trackingSession->started_at?->toISOString(),
                $trackingSession->ended_at?->toISOString(),
                $trackingSession->total_distance,
            ));

            return $trackingSession;
        } catch (QueryException $e) {
            // Handle unique constraint violation on end_request_id (race condition)
            $errorCode = $e->errorInfo[1] ?? null;
            if ($errorCode === 1062 && $endRequestId !== null) {
                throw ApiException::make(
                    ApiErrorCode::SESSION_NOT_FOUND,
                    'This end_request_id has already been used.'
                );
            }
            throw $e;
        }
    }

    public function recoverTrackingSession(User $driver, string $newTrackingInstanceId, string $newInstanceSecret): TrackingSession
    {
        return DB::transaction(function () use ($driver, $newTrackingInstanceId, $newInstanceSecret) {

            // Lock driver row to prevent concurrent recoveries
            $driver = User::whereKey($driver->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Find active session for driver (company isolation via global scope)
            $session = $this->trackingSessionRepository->active($driver);

            if (!$session) {
                throw ApiException::make(
                    ApiErrorCode::NO_ACTIVE_SESSION,
                    'لا توجد جلسة تتبع نشطة لهذا السائق.'
                );
            }

            // Lock the session row to prevent concurrent end/recovery
            $session = TrackingSession::where('id', $session->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->firstOrFail();

            // Invalidate old instance by overwriting with new values
            $session->update([
                'tracking_instance_id' => $newTrackingInstanceId,
                'instance_secret' => $newInstanceSecret,
            ]);

            return $session->fresh()->load(['driver', 'vehicle', 'company']);
        });
    }

    public function endBySystem(string $sessionId, \Carbon\Carbon $endedAt, string $reason): TrackingSession
    {
        $trackingSession = DB::transaction(function () use ($sessionId, $endedAt, $reason) {
            // Lock driver row
            $session = TrackingSession::where('id', $sessionId)
                ->lockForUpdate()
                ->firstOrFail();

            $driver = User::where('id', $session->driver_id)
                ->lockForUpdate()
                ->firstOrFail();

            // Idempotency: if already completed, return existing
            if ($session->status === 'completed') {
                return $session->fresh()->load('company');
            }

            // Only end active sessions
            if ($session->status !== 'active') {
                throw ApiException::make(
                    ApiErrorCode::SESSION_NOT_FOUND,
                    'Tracking session is not active.'
                );
            }

            $endRequestId = 'auto:' . $sessionId;

            // Check global uniqueness of end_request_id (pre-check)
            $existingSession = TrackingSession::where('end_request_id', $endRequestId)->first();
            if ($existingSession && $existingSession->id !== $sessionId) {
                throw ApiException::make(
                    ApiErrorCode::SESSION_NOT_FOUND,
                    'This end_request_id has already been used.'
                );
            }

            // Lock vehicle row
            $vehicle = Vehicle::whereKey($session->vehicle_id)
                ->lockForUpdate()
                ->firstOrFail();

            // End the session
            $session->update([
                'ended_at' => $endedAt,
                'end_request_id' => $endRequestId,
                'end_notification_sent' => false,
                'status' => 'completed',
            ]);

            // Set vehicle to idle if no other active sessions
            $activeSessionsOnVehicle = TrackingSession::where('vehicle_id', $vehicle->id)
                ->where('status', 'active')
                ->where('id', '!=', $session->id)
                ->first();

            if (!$activeSessionsOnVehicle) {
                $vehicle->update([
                    'status' => 'idle',
                ]);
            }

            $endedSession = $session->fresh()->load('company');

            // Write activity log
            $this->activityLogService->log(
                $driver,
                $endedSession,
                'auto_ended',
                $reason,
                null
            );

            return $endedSession;
        });

        event(new TrackingSessionEnded(
            $trackingSession->id,
            $trackingSession->company_id,
            $trackingSession->driver_id,
            $trackingSession->vehicle_id,
            $trackingSession->status,
            $trackingSession->started_at?->toISOString(),
            $trackingSession->ended_at?->toISOString(),
            $trackingSession->total_distance,
        ));

        return $trackingSession;
    }
    public function active(User $driver): ?TrackingSession
    {
        return $this->trackingSessionRepository->active($driver);
    }

    public function getAll(int $perPage = 50, ?string $cursor = null, array $filters = []): CursorPaginator
    {
        return $this->trackingSessionRepository->getAll($perPage, $cursor, $filters);
    }

    public function getLocations(
        TrackingSession $session,
        int $limit = 100,
        ?string $cursor = null
    ): CursorPaginator {
        return $this->trackingSessionRepository->getLocations(
            $session,
            $limit,
            $cursor
        );
    }
}
