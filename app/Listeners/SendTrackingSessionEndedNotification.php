<?php

namespace App\Listeners;

use App\Company\CompanyContext;
use App\Events\TrackingSessionEnded;
use App\Models\TrackingSession;
use App\Models\User;
use App\Notifications\TrackingSessionEndedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;

class SendTrackingSessionEndedNotification implements ShouldQueue
{
    public function __construct() {}

    public function handle(TrackingSessionEnded $event, CompanyContext $companyContext): void {
        $companyContext->set($event->companyId);

        try {
            // قفل صف الجلسة لمنع تكرار الإرسال عند إعادة معالجة الـ Queue Job
            $session = DB::transaction(function () use ($event) {
                $trackingSession = TrackingSession::where('id', $event->trackingSessionId)
                    ->where('company_id', $event->companyId)
                    ->lockForUpdate()
                    ->firstOrFail();

                // إذا تم إرسال الإشعار مسبقاً، لا تكرر الإرسال (Idempotency ضد إعادة معالجة الـ Queue)
                if ($trackingSession->end_notification_sent === true) {
                    return null;
                }

                $managers = User::where('role', 'manager')
                    ->where('company_id', $event->companyId)
                    ->get();

                foreach ($managers as $manager) {
                    $manager->notify(
                        new TrackingSessionEndedNotification(
                            $trackingSession->driver,
                            $trackingSession->vehicle
                        )
                    );
                }

                // تحديد أن الإشعار تم إرساله لهذه الجلسة
                $trackingSession->update([
                    'end_notification_sent' => true,
                ]);

                return $trackingSession;
            });

            if ($session === null) {
                return;
            }
        } finally {
            $companyContext->clear();
        }
    }
}
