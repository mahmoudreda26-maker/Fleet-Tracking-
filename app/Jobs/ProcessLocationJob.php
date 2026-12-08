<?php

namespace App\Jobs;

use App\Company\CompanyContext;
use App\Models\Company;
use App\Models\Location;
use App\Models\TrackingSession;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Throwable;

class ProcessLocationJob implements ShouldQueue, \Illuminate\Contracts\Queue\ShouldBeUnique
{
    use Queueable;

    public const MAX_ATTEMPTS = 3;
    public const LEASE_MINUTES = 30;

    public int $tries = self::MAX_ATTEMPTS;

    public int $backoff = 10;

    public int $timeout = 120;

    public function __construct(
        public string $locationId,
        public string $companyId
    ) {}

    public function uniqueId(): string
    {
        return 'process-location.' . $this->locationId;
    }

    public function handle(CompanyContext $companyContext): void
    {
        $companyContext->set($this->companyId);

        try {
            Company::where('id', $this->companyId)
                ->where('is_active', true)
                ->firstOrFail();

            $claimed = $this->claimLocation();

            if (!$claimed) {
                return;
            }

            $this->processLocation();
        } catch (Throwable $e) {
            $this->markFailed($e);

            throw $e;
        } finally {
            $companyContext->clear();
        }
    }

    public function failed(Throwable $e): void
    {
        try {
            $this->markFailed($e, $permanent = true);
        } catch (Throwable $e) {
            \Illuminate\Support\Facades\Log::error(
                'ProcessLocationJob.failed handler error',
                ['location_id' => $this->locationId, 'error' => $e->getMessage()]
            );
        }
    }

    public function backoff(): array
    {
        return [10, 30, 60];
    }
    protected ?string $claimedToken = null;

    protected function claimLocation(): bool
    {
        return DB::transaction(function () {
            $location = Location::where('id', $this->locationId)
                ->where('company_id', $this->companyId)
                ->lockForUpdate()
                ->first();

            if (!$location) {
                return false;
            }

            if ($location->processing_status === Location::STATUS_PROCESSED) {
                return false;
            }

            if ($location->processing_status === Location::STATUS_SKIPPED) {
                return false;
            }

            if ($location->processing_status === Location::STATUS_PROCESSING) {
                $leaseStart = $location->processing_started_at ?? $location->updated_at;
                if (!$leaseStart || $leaseStart->gt(now()->subMinutes(self::LEASE_MINUTES))) {
                    return false;
                }
            }

            $token = (string) \Illuminate\Support\Str::uuid();

            $location->update([
                'processing_status' => Location::STATUS_PROCESSING,
                'processing_token' => $token,
                'processing_started_at' => now(),
                'processing_attempts' => $location->processing_attempts + 1,
                'last_processing_error' => null,
                'processing_skip_reason' => null,
                'processed_at' => null,
            ]);

            $this->claimedToken = $token;

            return true;
        });
    }

    protected function processLocation(): void
    {
        DB::transaction(function () {
            $location = Location::where('id', $this->locationId)
                ->where('company_id', $this->companyId)
                ->lockForUpdate()
                ->first();

            if (!$location) {
                return;
            }

            if ($this->claimedToken === null || $location->processing_token !== $this->claimedToken) {
                throw new \RuntimeException('Processing token mismatch; stale job aborted.');
            }

            $session = TrackingSession::where(
                'id',
                $location->tracking_session_id
            )
                ->lockForUpdate()
                ->first();

            if (!$session) {
                $this->markSkipped($location, 'missing_session');
                return;
            }

            if ($session->status === 'completed') {
                if (
                    !$session->ended_at ||
                    $location->recorded_at > $session->ended_at
                ) {
                    $this->markSkipped($location, 'session_completed_recorded_after_ended');
                    return;
                }
            } elseif ($session->status !== 'active') {
                $this->markSkipped($location, 'session_not_active');
                return;
            }

            $locations = Location::where(
                'tracking_session_id',
                $session->id
            )
                ->where('company_id', $this->companyId)
                ->when(
                    $session->status === 'completed',
                    fn ($query) => $query->where(
                        'recorded_at',
                        '<=',
                        $session->ended_at
                    )
                )
                ->orderBy('recorded_at')
                ->orderBy('id')
                ->get([
                    'id',
                    'latitude',
                    'longitude',
                    'recorded_at',
                ]);

            $totalDistance = 0.0;
            $previousLocation = null;

            foreach ($locations as $currentLocation) {
                if ($previousLocation !== null) {
                    $lat1 = deg2rad((float) $previousLocation->latitude);
                    $lon1 = deg2rad((float) $previousLocation->longitude);
                    $lat2 = deg2rad((float) $currentLocation->latitude);
                    $lon2 = deg2rad((float) $currentLocation->longitude);
                    $deltaLat = $lat2 - $lat1;
                    $deltaLon = $lon2 - $lon1;
                    $a = sin($deltaLat / 2) ** 2
                        + cos($lat1) * cos($lat2) * sin($deltaLon / 2) ** 2;
                    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
                    $totalDistance += 6371000 * $c;
                }
                $previousLocation = $currentLocation;
            }

            $session->total_distance = $totalDistance;
            $session->save();

            $updated = Location::where('id', $location->id)
                ->where('company_id', $this->companyId)
                ->where('processing_token', $this->claimedToken)
                ->update([
                    'processing_status' => Location::STATUS_PROCESSED,
                    'processed_at' => Carbon::now(),
                    'last_processing_error' => null,
                    'processing_skip_reason' => null,
                ]);

            if ($updated === 0) {
                throw new \RuntimeException('Processing token mismatch; stale job aborted.');
            }
        });
    }

    protected function markSkipped(Location $location, string $reason): void
    {
        Location::where('id', $location->id)
            ->where('company_id', $this->companyId)
            ->where('processing_token', $this->claimedToken)
            ->update([
                'processing_status' => Location::STATUS_SKIPPED,
                'processing_skip_reason' => $reason,
                'processed_at' => null,
                'last_processing_error' => null,
            ]);
    }

    protected function markFailed(Throwable $e, bool $permanent = false): void
    {
        Location::where('id', $this->locationId)
            ->where('company_id', $this->companyId)
            ->where('processing_token', $this->claimedToken)
            ->update([
                'processing_status' => Location::STATUS_FAILED,
                'last_processing_error' => $e->getMessage(),
                'processing_skip_reason' => null,
                'processed_at' => null,
            ]);
    }

}

