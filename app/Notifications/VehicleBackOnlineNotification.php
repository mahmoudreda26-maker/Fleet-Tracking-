<?php

namespace App\Notifications;

use App\Models\Vehicle;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class VehicleBackOnlineNotification extends Notification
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
            'title' => 'المركبة عادت متصلة',
            'message' => "المركبة {$this->vehicle->plate_number} عادت متصلة بالإنترنت.",
            'type' => 'vehicle_back_online',
            'vehicle' => [
                'id' => $this->vehicle->id,
                'plate_number' => $this->vehicle->plate_number,
                'model' => $this->vehicle->model,
            ],
            'company_id' => $this->vehicle->company_id,
        ];
    }
}
