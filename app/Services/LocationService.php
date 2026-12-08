<?php

namespace App\Services;

use App\Company\CompanyContext;
use App\Exceptions\ApiException;
use App\Jobs\ProcessLocationJob;
use App\Models\Location;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Repositories\LocationRepository;
use App\Repositories\TrackingSessionRepository;
use App\Support\ApiErrorCode;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LocationService
{
    public function __construct(
        protected LocationRepository $locationRepository,
        protected TrackingSessionRepository $trackingSessionRepository,
        protected CompanyContext $companyContext
    ) {}

    public function history(User $user, array $data)
    {
        $companyId = $user->company_id;

        if ($user->role === 'driver') {
            // Driver can only see their own locations.
            $data['user_id'] = $user->id;

            unset(
                $data['driver_id'],
                $data['vehicle_id']
            );

            if (!empty($data['session_id'])) {
                $sessionExists = $this->locationRepository
                    ->driverSessionExists(
                        $data['session_id'],
                        $user->id,
                        $companyId
                    );

                if (!$sessionExists) {
                    throw ApiException::make(
                        ApiErrorCode::SESSION_NOT_FOUND,
                        'Tracking session not found.'
                    );
                }
            }
        } elseif ($user->role === 'manager') {

            if (!empty($data['driver_id'])) {
                $exists = $this->locationRepository
                    ->companyDriverExists(
                        $data['driver_id'],
                        $companyId
                    );

                if (!$exists) {
                    throw ApiException::make(
                        ApiErrorCode::RECORD_NOT_FOUND,
                        'Driver not found.'
                    );
                }

                $data['user_id'] = $data['driver_id'];
                unset($data['driver_id']);
            }

            if (!empty($data['vehicle_id'])) {
                $exists = $this->locationRepository
                    ->companyVehicleExists(
                        $data['vehicle_id'],
                        $companyId
                    );

                if (!$exists) {
                    throw ApiException::make(
                        ApiErrorCode::RECORD_NOT_FOUND,
                        'Vehicle not found.'
                    );
                }
            }

            if (!empty($data['session_id'])) {
                $exists = $this->locationRepository
                    ->companySessionExists(
                        $data['session_id'],
                        $companyId
                    );

                if (!$exists) {
                    throw ApiException::make(
                        ApiErrorCode::SESSION_NOT_FOUND,
                        'Tracking session not found.'
                    );
                }
            }
        }

        return $this->locationRepository->history($data);
    }

    public function latest(Vehicle $vehicle): ?Location
    {
        return $this->locationRepository->latest($vehicle);
    }

    public function latestLocations()
    {
        return $this->locationRepository->latestLocations();
    }

    public function syncLocations(array $locations): array
    {
        $successful = [];
        $alreadySynced = [];
        $failed = [];

        $companyId = $this->companyContext->id();
        $user = auth()->user();

        $vehicle = Vehicle::where('user_id', $user->id)
            ->where('company_id', $companyId)
            ->first();

        if (!$vehicle) {
            throw new \RuntimeException(
                'Driver has no assigned vehicle.'
            );
        }

        foreach ($locations as $location) {
            try {
                $clientUuid = $location['client_uuid'];

                // Duplicate handling
                $existingLocation = $this->locationRepository
                    ->findByClientUuid($clientUuid, $companyId);

                if ($existingLocation) {
                    $alreadySynced[] = $clientUuid;
                    continue;
                }

                $recordedAt = Carbon::parse(
                    $location['recorded_at']
                );

                // Process location inside transaction
                $createdLocation = DB::transaction(function () use (
                    $location,
                    $recordedAt,
                    $clientUuid,
                    $companyId,
                    $user,
                    $vehicle
                ) {
                    $sessionId = $location['session_id'] ?? null;

                    if ($sessionId) {
                        $session = $this->trackingSessionRepository
                            ->findByIdAndDriver($sessionId, $user->id);

                        if (!$session || (string) $session->company_id !== $companyId) {
                            throw new \RuntimeException(
                                'No valid tracking session for this driver and company.'
                            );
                        }
                    } else {
                        $session = $this->trackingSessionRepository
                            ->findSessionForLocation(
                                $user->id,
                                $recordedAt->format('Y-m-d H:i:s')
                            );

                        if (!$session || (string) $session->company_id !== $companyId) {
                            throw new \RuntimeException(
                                'No valid tracking session for recorded_at.'
                            );
                        }
                    }

                    // Lock session and validate its status
                    $session = TrackingSession::where('id', $session->id)
                        ->where('driver_id', $user->id)
                        ->where('company_id', $companyId)
                        ->where(function ($query) use ($recordedAt) {
                            $query->where('status', 'active')
                                ->orWhere(function ($q) use ($recordedAt) {
                                    $q->where('status', 'completed')
                                        ->where('ended_at', '>=', $recordedAt);
                                });
                        })
                        ->lockForUpdate()
                        ->firstOrFail();

                    // Validate vehicle ownership
                    if ($session->vehicle_id !== $vehicle->id) {
                        throw new \RuntimeException(
                            'Vehicle and tracking session mismatch.'
                        );
                    }

                    // Validate Tracking Instance using the session as source of truth
                    if ($session->tracking_instance_id !== null) {
                        $trackingInstanceId = $location['tracking_instance_id'] ?? null;
                        $instanceSecret = $location['instance_secret'] ?? null;

                        if (
                            $trackingInstanceId === null ||
                            (string) $session->tracking_instance_id !== (string) $trackingInstanceId
                        ) {
                            throw new \RuntimeException(
                                'Tracking instance mismatch.'
                            );
                        }

                        if ($instanceSecret === null || $instanceSecret === '') {
                            throw new \RuntimeException(
                                'Instance secret is required.'
                            );
                        }

                        if (!$session->verifyInstanceSecret($instanceSecret)) {
                            throw new \RuntimeException(
                                'Invalid instance secret.'
                            );
                        }
                    }

                    $type = $location['type'] ?? 'normal';

                    return $this->locationRepository->create([
                        'company_id' => $companyId,
                        'user_id' => $user->id,
                        'vehicle_id' => $vehicle->id,
                        'tracking_session_id' => $session->id,
                        'client_uuid' => $clientUuid,
                        'latitude' => $location['latitude'],
                        'longitude' => $location['longitude'],
                        'speed' => $location['speed'] ?? null,
                        'accuracy' => $location['accuracy'] ?? null,
                        'heading' => $location['heading'] ?? null,
                        'type' => $type,
                        'recorded_at' => $recordedAt,
                        'received_at' => now(),
                        'processing_status' => Location::STATUS_PENDING,
                    ]);
                });

                // Dispatch job after transaction
                try {
                    ProcessLocationJob::dispatch($createdLocation->id, $companyId);
                } catch (\Throwable $e) {
                    $failed[] = [
                        'client_uuid' => $clientUuid,
                        'reason' => 'Failed to queue location processing job.',
                    ];
                    continue;
                }

                $successful[] = $createdLocation->client_uuid;
            } catch (\RuntimeException $e) {
                $failed[] = [
                    'client_uuid' => $location['client_uuid'] ?? null,
                    'reason' => $e->getMessage(),
                ];
            } catch (\Throwable $e) {
                if ($e instanceof QueryException && $this->isUniqueConstraintViolation($e)) {
                    $existingLocation = $this->locationRepository
                        ->findByClientUuid($clientUuid, $companyId);

                    if ($existingLocation) {
                        $alreadySynced[] = $clientUuid;
                        continue;
                    }
                }

                $failed[] = [
                    'client_uuid' => $location['client_uuid'] ?? null,
                    'reason' => 'Unable to sync this location.',
                ];
            }
        }

        return [
            'successful' => $successful,
            'already_synced' => $alreadySynced,
            'failed' => $failed,
        ];
    }

    private function isUniqueConstraintViolation(QueryException $e): bool
    {
        $errorCode = $e->errorInfo[1] ?? null;

        return $errorCode === 1062;
    }
}
