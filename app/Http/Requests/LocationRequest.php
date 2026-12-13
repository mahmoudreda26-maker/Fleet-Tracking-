<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'session_id' => [
                'sometimes',
                'string',
                'uuid',
                Rule::exists('tracking_sessions', 'id'),
            ],
            'client_uuid' => [
                'sometimes',
                'string',
                'uuid',
            ],
            'type' => [
                'sometimes',
                'string',
                Rule::in(['normal', 'stop', 'departure']),
            ],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'speed' => ['nullable', 'numeric', 'min:0'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'heading' => ['nullable', 'numeric', 'between:0,359.99'],
            'recorded_at' => ['required', 'date'],
        ];
    }

    public function  validatedData($keys = null)
    {
        $validated = parent::validated($keys);
        unset($validated['company_id']);

        return $validated;
    }
}
