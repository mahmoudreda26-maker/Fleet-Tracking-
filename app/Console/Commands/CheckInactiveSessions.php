<?php

namespace App\Console\Commands;

use App\Company\CompanyContext;
use App\Models\Company;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\AutoEndTrackingNotification;
use App\Notifications\VehicleBackOnlineNotification;
use App\Notifications\VehicleOfflineNotification;
use App\Services\TrackingSessionService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class CheckInactiveSessions extends Command
{
    protected $signature = 'sessions:check-inactive';
    protected $description = 'End tracking sessions that have been inactive for the company timeout period';

    public function __construct(
        protected TrackingSessionService $trackingSessionService
    ) {
        parent::__construct();
    }

    public function handle(CompanyContext $companyContext): int
    {
        $companies = Company::all();

        foreach ($companies as $company) {
            $companyContext->set($company->id);

            try {
                $timeoutMinutes = (int) ($company->settings['auto_end_timeout_minutes'] ?? 30);
                $cutoffTime = Carbon::now()->subMinutes($timeoutMinutes);

                // الحصول على مديري الشركة للإشعارات
                $managers = User::where('company_id', $company->id)
                    ->where('role', 'manager')
                    ->get();

                // فحص حالة المركبات (Offline / Back Online) - مستقل عن Auto-End
                $vehicles = $company->vehicles;
                foreach ($vehicles as $vehicle) {
                    $this->checkVehicleOfflineStatus($vehicle, $cutoffTime, $managers);
                }

                // إنهاء الجلسات النشطة التي وصلت لمهلة الخمول
                $sessions = TrackingSession::where('company_id', $company->id)
                    ->where('status', 'active')
                    ->with(['vehicle', 'driver'])
                    ->get();

                foreach ($sessions as $session) {
                    $this->checkSessionAutoEnd($session, $cutoffTime, $timeoutMinutes, $managers);
                }
            } finally {
                $companyContext->clear();
            }
        }

        return 0;
    }

    /**
     * فحص حالة اتصال المركبة وإرسال إشعارات Offline/Back Online.
     */
    protected function checkVehicleOfflineStatus(Vehicle $vehicle, Carbon $cutoffTime, $managers): void
    {
        $lastHeartbeat = $vehicle->last_heartbeat_at
            ? Carbon::parse($vehicle->last_heartbeat_at)
            : null;

        $lastLocation = $vehicle->locations()
            ->latest('recorded_at')
            ->first()?->recorded_at;

        $lastActivity = null;
        if ($lastHeartbeat && $lastLocation) {
            $lastActivity = Carbon::parse(max($lastHeartbeat, $lastLocation));
        } elseif ($lastHeartbeat) {
            $lastActivity = $lastHeartbeat;
        } elseif ($lastLocation) {
            $lastActivity = Carbon::parse($lastLocation);
        }

        $isOffline = !$lastActivity || $lastActivity->lt($cutoffTime);

        if ($isOffline && !$vehicle->wasOfflineNotified()) {
            // المركبة أصبحت غير متصلة - إرسال إشعار مرة واحدة وحفظ الحالة في قاعدة البيانات
            $vehicle->markAsOffline();

            foreach ($managers as $manager) {
                $manager->notify(new VehicleOfflineNotification($vehicle));
            }

            $this->info("Vehicle {$vehicle->plate_number} is offline. Notified managers.");
        } elseif (!$isOffline && $vehicle->wasOfflineNotified()) {
            // المركبة عادت للاتصال - إرسال إشعار عودة وحذف حالة الانقطاع
            $vehicle->markAsOnline();

            foreach ($managers as $manager) {
                $manager->notify(new VehicleBackOnlineNotification($vehicle));
            }

            $this->info("Vehicle {$vehicle->plate_number} is back online. Notified managers.");
        }
    }

    /**
     * فحص ما إذا كانت الجلسة يجب إنهاؤها تلقائياً بسبب الخمول.
     */
    protected function checkSessionAutoEnd(TrackingSession $session, Carbon $cutoffTime, int $timeoutMinutes, $managers): void
    {
        $vehicle = $session->vehicle;
        if (!$vehicle) {
            return;
        }

        // تحديد آخر نشاط للجلسة: Heartbeat أو Location أو started_at ك fallback
        $lastHeartbeat = $vehicle->last_heartbeat_at
            ? Carbon::parse($vehicle->last_heartbeat_at)
            : null;

        $lastLocation = $session->locations()
            ->latest('recorded_at')
            ->first()?->recorded_at;

        // إذا لم يكن هناك أي نشاط، استخدم started_at كمرجع لمنع إنهاء الجلسات الجديدة فوراً
        $lastActivity = null;
        if ($lastHeartbeat && $lastLocation) {
            $lastActivity = Carbon::parse(max($lastHeartbeat, $lastLocation));
        } elseif ($lastHeartbeat) {
            $lastActivity = $lastHeartbeat;
        } elseif ($lastLocation) {
            $lastActivity = Carbon::parse($lastLocation);
        } else {
            // لا يوجد نشاط بعد - استخدم وقت بدء الجلسة كمرجع
            $lastActivity = Carbon::parse($session->started_at);
        }

        // إذا كانت الجلسة بدأت منذ أقل من مهلة الخمول، لا ننهيها حتى لو لم يكن هناك نشاط
        $sessionStartTime = Carbon::parse($session->started_at);
        if ($sessionStartTime->gt($cutoffTime)) {
            return;
        }

        // إذا كان آخر نشاط بعد وقت القطع، الجلسة لا تزال نشطة
        if ($lastActivity && $lastActivity->gte($cutoffTime)) {
            return;
        }

        // إنهاء الجلسة تلقائياً
        try {
            $this->trackingSessionService->endBySystem(
                $session->id,
                $session->started_at->copy()->addMinutes($timeoutMinutes),
                'Auto-ended due to inactivity.'
            );

            // إرسال إشعار Auto-End لمديري الشركة
            foreach ($managers as $manager) {
                $manager->notify(new AutoEndTrackingNotification($session));
            }

            $this->info("Auto-ended session {$session->id} for company {$session->company_id} (driver: {$session->driver_id}).");
        } catch (\App\Exceptions\ApiException $e) {
            // الجلسة ربما تم إنهاؤها بواسطة عملية أخرى (Race Condition) - تجاهل
            $this->warn("Could not auto-end session {$session->id}: " . $e->getMessage());
        } catch (\Throwable $e) {
            // أخطاء غير متوقعة - يجب أن تظهر كأخطاء فعلية
            $this->error("Unexpected error auto-ending session {$session->id}: " . $e->getMessage());
            \Illuminate\Support\Facades\Log::error('CheckInactiveSessions unexpected error', [
                'session_id' => $session->id,
                'exception' => $e->getMessage(),
            ]);
        }
    }
}
