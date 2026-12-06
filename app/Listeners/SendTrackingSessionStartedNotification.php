<?php

namespace App\Listeners;

use App\Company\CompanyContext;
use App\Events\TrackingSessionStarted;
use App\Models\User;
use App\Models\TrackingSession;
use App\Notifications\TrackingSessionStartedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendTrackingSessionStartedNotification implements ShouldQueue
{
    public function __construct() {}

    public function handle(TrackingSessionStarted $event, CompanyContext $companyContext): void {
        $companyContext->set($event->companyId);

        try {
            $trackingSession = TrackingSession::where('id', $event->trackingSessionId)
                ->where('company_id', $event->companyId)
                ->with(['driver', 'vehicle'])
                ->firstOrFail();

            $managers = User::where('role', 'manager')
                ->where('company_id', $event->companyId)
                ->get();

            foreach ($managers as $manager) {
                $manager->notify(
                    new TrackingSessionStartedNotification(
                        $trackingSession->driver,
                        $trackingSession->vehicle
                    )
                );
            }
        } finally {
            $companyContext->clear();
        }
    }
}
