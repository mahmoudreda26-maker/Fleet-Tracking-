<?php

namespace App\Jobs;

use App\Company\CompanyContext;
use App\Models\Company;
use App\Models\Location;
use App\Models\TrackingSession;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ProcessLocationJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $locationId,
        public string $companyId
    ) {}

    public function handle(CompanyContext $companyContext): void
    {
        $companyContext->set($this->companyId);

        try {
            Company::where('id', $this->companyId)
                ->where('is_active', true)
                ->firstOrFail();

            DB::transaction(function () {
                $location = Location::where('id', $this->locationId)
                    ->where('company_id', $this->companyId)
                    ->first();

                if (!$location) {
                    return;
                }

                $session = TrackingSession::where(
                    'id',
                    $location->tracking_session_id
                )
                    ->lockForUpdate()
                    ->first();

                if (!$session) {
                    return;
                }

                // لا نقبل النقاط المسجلة بعد انتهاء الجلسة.
                if ($session->status === 'completed') {
                    if (
                        !$session->ended_at ||
                        $location->recorded_at > $session->ended_at
                    ) {
                        return;
                    }
                } elseif ($session->status !== 'active') {
                    return;
                }

                // جلب جميع النقاط المؤهلة بترتيبها الزمني.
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
                            + cos($lat1)
                            * cos($lat2)
                            * sin($deltaLon / 2) ** 2;

                        $c = 2 * atan2(
                            sqrt($a),
                            sqrt(1 - $a)
                        );

                        $totalDistance += 6371000 * $c;
                    }

                    $previousLocation = $currentLocation;
                }

                // استبدال الإجمالي بالقيمة المعاد حسابها،
                // بدلًا من إضافة مسافة جديدة إلى قيمة قديمة.
                $session->total_distance = $totalDistance;
                $session->save();
            });
        } finally {
            $companyContext->clear();
        }
    }
}
