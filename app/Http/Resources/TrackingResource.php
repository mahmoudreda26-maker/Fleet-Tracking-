<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrackingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'vehicle' => [
                'vehicle_id' => $this->vehicle_id,
                'plate_number' => $this->vehicle->plate_number,
            ],

            'driver' => [
                'id' => $this->driver?->id,
                'name' => $this->driver?->name,
            ],

            'location' => [
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
                'accuracy' => $this->accuracy,
                'speed' => $this->speed,
                'heading' => $this->heading,
                'recorded_at' => $this->recorded_at,
            ],
            'company' => $this->whenLoaded('company', function () {
                return [
                    'id'   => $this->company->id,
                    'name' => $this->company->name,
                    'slug' => $this->company->slug,
                ];
            }),
        ];
    }
}
