<?php

namespace App\Services;

use App\Company\CompanyContext;
use App\Models\Location;
use App\Models\TrackingSession;
use App\Jobs\ProcessLocationJob;
use App\Models\Vehicle;
use App\Repositories\LocationRepository;
use App\Repositories\TrackingSessionRepository;
use App\Support\ApiErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

class LocationService
{
    public function __construct(
        protected LocationRepository $locationRepository,
        protected TrackingSessionRepository $trackingSessionRepository,
        protected CompanyContext $companyContext
    ) {}

    public function history(array $data)
    {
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

                // Duplicate handling: التحقق من وجود الموقع مسبقاً عبر client_uuid ضمن نفس الشركة
                $existingLocation = $this->locationRepository
                    ->findByClientUuid($clientUuid, $companyId);

                if ($existingLocation) {
                    $alreadySynced[] = $clientUuid;
                    continue;
                }

                $recordedAt = Carbon::parse(
                    $location['recorded_at']
                );

                // معالجة الموقع داخل Transaction مع قفل الجلسة
                $createdLocation = DB::transaction(function () use (
                    $location,
                    $recordedAt,
                    $clientUuid,
                    $companyId,
                    $user,
                    $vehicle
                ) {
                    // تحديد الجلسة: إذا تم إرسال session_id، التحقق من ملكيتها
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
                        // البحث عن الجلسة النشطة التي تشمل recorded_at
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

                    // قفل الجلسة والتحقق من أنها نشطة أو مكتملة (إذا كان recorded_at ضمن فترة الرحلة)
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

                    // التحقق من أن المركبة مرتبطة بهذه الجلسة
                    if ($session->vehicle_id !== $vehicle->id) {
                        throw new \RuntimeException(
                            'Vehicle and tracking session mismatch.'
                        );
                    }

                    // التحقق من ملكية Tracking Instance إذا تم توفيرها
                    $trackingInstanceId = $location['tracking_instance_id'] ?? null;
                    if ($trackingInstanceId !== null && $session->tracking_instance_id !== null) {
                        if ($session->tracking_instance_id !== $trackingInstanceId) {
                            throw new \RuntimeException(
                                'Tracking instance mismatch.'
                            );
                        }
                        if (isset($location['instance_secret'])) {
                            if (!$session->verifyInstanceSecret($location['instance_secret'])) {
                                throw new \RuntimeException(
                                    'Invalid instance secret.'
                                );
                            }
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
                    ]);
                });

                // Dispatch job بعد نجاح الـ Transaction
                try {
                    ProcessLocationJob::dispatch($createdLocation->id, $companyId);
                } catch (\Throwable $e) {
                    // إذا فشل Dispatch، لا نعطي العميل نجاحاً مضللاً
                    $failed[] = [
                        'client_uuid' => $clientUuid,
                        'reason' => 'Failed to queue location processing job.',
                    ];
                    continue;
                }

                $successful[] = $createdLocation->client_uuid;
            } catch (\RuntimeException $e) {
                // أخطاء التحقق من الجلسة أو烫لم 않وجد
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
                    'reason' => "Unable to sync this location.",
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

        return $errorCode === 1062; // MySQL Duplicate entry
    }
}
