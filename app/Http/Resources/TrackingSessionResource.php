<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrackingSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,

            'tracking_instance_id' => $this->tracking_instance_id,

            'driver' => [
                'id' => $this->driver?->id,
                'name' => $this->driver?->name,
            ],

            'vehicle' => [
                'id' => $this->vehicle?->id,
                'plate_number' => $this->vehicle?->plate_number,
            ],

            'started_at' => $this->started_at,
            'ended_at' => $this->ended_at,

            'end_request_id' => $this->when(
                $this->end_request_id,
                fn () => $this->end_request_id
            ),

            'status' => $this->status,

            'company' => $this->whenLoaded('company', function () {
                return [
                    'id' => $this->company->id,
                    'name' => $this->company->name,
                    'slug' => $this->company->slug,
                    'timezone' => $this->company->timezone,
                ];
            }),
        ];
    }
}
