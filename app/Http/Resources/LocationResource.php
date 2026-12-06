<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LocationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'session_id' => $this->tracking_session_id,
            'driver_id' => $this->user_id,
            'vehicle_id' => $this->vehicle_id,
            'type' => $this->type,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'accuracy' => $this->accuracy,
            'speed' => $this->speed,
            'heading' => $this->heading,
            'recorded_at' => $this->recorded_at,
            'updated_at' => $this->updated_at,
            'company' => $this->whenLoaded('company', function () {
                return [
                    'id'       => $this->company->id,
                    'name'     => $this->company->name,
                    'slug'     => $this->company->slug,
                    'timezone' => $this->company->timezone,
                ];
            }),
        ];
    }
}