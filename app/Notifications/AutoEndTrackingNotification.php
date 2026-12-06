<?php

namespace App\Notifications;

use App\Models\TrackingSession;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class AutoEndTrackingNotification extends Notification
{
    use Queueable;

    public function __construct(
        public TrackingSession $session
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'إنهاء تلقائي للرحلة',
            'message' => "تم إنهاء رحلة التتبع للرقم {$this->session->vehicle?->plate_number} تلقائياً بسبب عدم نشاط لمدة 30 دقيقة.",
            'type' => 'auto_end_tracking',
            'session' => [
                'id' => $this->session->id,
                'vehicle_id' => $this->session->vehicle_id,
                'driver_id' => $this->session->driver_id,
                'status' => $this->session->status,
            ],
            'company_id' => $this->session->company_id,
        ];
    }
}
