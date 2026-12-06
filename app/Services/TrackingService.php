<?php

namespace App\Services;

use App\Company\CompanyContext;
use App\Events\LocationUpdated;
use App\Models\Location;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\ApiErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class TrackingService
{
    public bool $wasDuplicate = false;

    public function __construct(
        protected CompanyContext $companyContext
    ) {}

    public function updateAndBroadcastLocation(
        User $user,
        array $data
    ): Location {

        $this->wasDuplicate = false;

        $companyId = $this->companyContext->id();
        $sessionId = $data['session_id'] ?? null;
        $clientUuid = $data['client_uuid'] ?? null;

        try {
            $location = DB::transaction(function () use ($user, $companyId, $data, $sessionId, $clientUuid) {
                // Lock Vehicle
                $vehicle = Vehicle::where('user_id', $user->id)
                    ->where('company_id', $companyId)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Lock TrackingSession
                if ($sessionId) {
                    $recordedAt = $data['recorded_at'] ?? now();

                    $session = TrackingSession::where('id', $sessionId)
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

                    // التحقق من أن المركبة مرتبطة بهذه الجلسة
                    if ($session->vehicle_id !== $vehicle->id) {
                        throw ApiException::make(
                            ApiErrorCode::SESSION_NOT_FOUND,
                            'Vehicle and tracking session mismatch.'
                        );
                    }

                    // التحقق من ملكية Tracking Instance إذا تم توفيرها
                    $trackingInstanceId = $data['tracking_instance_id'] ?? null;
                    if ($trackingInstanceId !== null && $session->tracking_instance_id !== null) {
                        if ($session->tracking_instance_id !== $trackingInstanceId) {
                            throw ApiException::make(
                                ApiErrorCode::SESSION_NOT_FOUND,
                                'Tracking instance mismatch.'
                            );
                        }
                        if (isset($data['instance_secret'])) {
                            if (!$session->verifyInstanceSecret($data['instance_secret'])) {
                                throw ApiException::make(
                                    ApiErrorCode::SESSION_NOT_FOUND,
                                    'Invalid instance secret.'
                                );
                            }
                        }
                    }

                    // إذا كانت الجلسة مكتملة، لا نحدث حالة المركبة
                    $isCompletedSession = $session->status === 'completed';
                } else {
                    // البحث عن الجلسة النشطة للسائق مع قفل (فقط الجلسات النشطة)
                    $session = TrackingSession::where('driver_id', $user->id)
                        ->where('vehicle_id', $vehicle->id)
                        ->where('company_id', $companyId)
                        ->where('status', 'active')
                        ->latest('started_at')
                        ->lockForUpdate()
                        ->firstOrFail();

                    $isCompletedSession = false;
                }

                // Idempotency: إذا تم توفير client_uuid والموقع موجود مسبقاً في نفس الشركة، أعده بدون بث
                if ($clientUuid !== null) {
                    $existingLocation = Location::where('client_uuid', $clientUuid)
                        ->where('company_id', $companyId)
                        ->first();

                    if ($existingLocation) {
                        $this->wasDuplicate = true;

                        return $existingLocation;
                    }
                }

                $locationData = [
                    'tracking_session_id' => $session->id,
                    'vehicle_id' => $vehicle->id,
                    'user_id' => $user->id,
                    'latitude' => $data['latitude'],
                    'longitude' => $data['longitude'],
                    'speed' => $data['speed'] ?? null,
                    'accuracy' => $data['accuracy'] ?? null,
                    'heading' => $data['heading'] ?? null,
                    'type' => $data['type'] ?? 'normal',
                    'recorded_at' => $data['recorded_at'] ?? now(),
                ];

                if ($clientUuid !== null) {
                    $locationData['client_uuid'] = $clientUuid;
                }

                $location = Location::create($locationData);

                // لا نحدث حالة المركبة إذا كانت الجلسة مكتملة
                if (!$isCompletedSession) {
                    $vehicle->update([
                        'status' => 'active',
                    ]);
                }

                return $location;
            });
        } catch (QueryException $e) {
            // معالجة Unique Constraint Violation للطلبات المتزامنة على client_uuid
            if ($clientUuid !== null && $this->isUniqueConstraintViolation($e)) {
                $existingLocation = Location::where('client_uuid', $clientUuid)
                    ->where('company_id', $companyId)
                    ->first();

                if ($existingLocation) {
                    $this->wasDuplicate = true;

                    return $existingLocation;
                }
            }

            throw $e;
        }

        if (!$this->wasDuplicate) {
            event(new LocationUpdated(
                $location->id,
                $location->tracking_session_id,
                $location->company_id,
                $location->user_id,
                $location->vehicle_id,
                (float) $location->latitude,
                (float) $location->longitude,
                $location->accuracy !== null ? (float) $location->accuracy : null,
                $location->speed !== null ? (float) $location->speed : null,
                $location->heading !== null ? (float) $location->heading : null,
                (string) $location->recorded_at,
            ));
        }

        return $location;
    }

    private function isUniqueConstraintViolation(QueryException $e): bool
    {
        $errorCode = $e->errorInfo[1] ?? null;

        return $errorCode === 1062; // MySQL Duplicate entry
    }
}
