<?php

namespace App\Notifications;

use App\Models\Vehicle;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class VehicleOfflineNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Vehicle $vehicle
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'المركبة غير متصلة',
            'message' => "المركبة {$this->vehicle->plate_number} غير متصلة بالإنترنت (انقطاع heartbeat والموقع لمدة 30 دقيقة).",
            'type' => 'vehicle_offline',
            'vehicle' => [
                'id' => $this->vehicle->id,
                'plate_number' => $this->vehicle->plate_number,
                'model' => $this->vehicle->model,
            ],
            'company_id' => $this->vehicle->company_id,
        ];
    }
}
