<?php

namespace App\Services;

use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\VehicleOfflineNotification;
use App\Notifications\VehicleBackOnlineNotification;
use Illuminate\Support\Facades\DB;

class VehicleConnectivityService
{
    public const OFFLINE_AFTER_MINUTES = 30;

    public function checkVehicle(Vehicle $vehicle): void
    {
        DB::transaction(function () use ($vehicle) {
            $v = Vehicle::where('id', $vehicle->id)->lockForUpdate()->first();
            if (!$v) {
                return;
            }

            // Effective last activity = max(last heartbeat, last received location).
            // Never use created_at as activity.
            $lastHeartbeat = $v->last_heartbeat_at;
            $lastLocationReceivedAt = \App\Models\Location::where('vehicle_id', $v->id)
                ->max('received_at');
            $lastLocationReceivedAt = $lastLocationReceivedAt ? \Carbon\Carbon::parse($lastLocationReceivedAt) : null;

            $lastActivity = null;
            if ($lastHeartbeat && $lastLocationReceivedAt) {
                $lastActivity = $lastHeartbeat->gt($lastLocationReceivedAt) ? $lastHeartbeat : $lastLocationReceivedAt;
            } elseif ($lastHeartbeat) {
                $lastActivity = $lastHeartbeat;
            } elseif ($lastLocationReceivedAt) {
                $lastActivity = $lastLocationReceivedAt;
            }

            // If no activity ever, do not flag offline (no false positives).
            if (!$lastActivity) {
                return;
            }

            $isStale = $lastActivity->lt(now()->subMinutes(self::OFFLINE_AFTER_MINUTES));

            if ($v->is_offline) {
                if (!$isStale) {
                    $v->update([
                        'is_offline' => false,
                        'offline_notified_at' => null,
                    ]);
                    $this->notifyManagers($v, new VehicleBackOnlineNotification($v));
                }
            } else {
                if ($isStale) {
                    $v->update([
                        'is_offline' => true,
                        'offline_notified_at' => now(),
                    ]);
                    $this->notifyManagers($v, new VehicleOfflineNotification($v));
                }
            }
        });
    }

    public function checkAll(): void
    {
        $companies = \App\Models\Company::where('is_active', true)->get(['id']);

        foreach ($companies as $company) {
            $context = app(\App\Company\CompanyContext::class);
            $context->set($company->id);

            try {
                Vehicle::where('company_id', $company->id)->chunkById(100, function ($vehicles) {
                    foreach ($vehicles as $vehicle) {
                        $this->checkVehicle($vehicle);
                    }
                });
            } finally {
                $context->clear();
            }
        }
    }

    protected function notifyManagers(Vehicle $vehicle, $notification): void
    {
        User::where('company_id', $vehicle->company_id)
            ->where('role', 'manager')
            ->get()
            ->each(function (User $manager) use ($notification) {
                $manager->notify($notification);
            });
    }
}
