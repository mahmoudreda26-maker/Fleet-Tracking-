<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncLocationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'locations' => [
                'required',
                'array',
                'min:1',
                'max:100',
            ],

            'locations.*.client_uuid' => [
                'required',
                'uuid',
            ],

            'locations.*.session_id' => [
                'sometimes',
                'string',
                'uuid',
                Rule::exists('tracking_sessions', 'id'),
            ],

            'locations.*.type' => [
                'sometimes',
                'string',
                Rule::in(['normal', 'stop', 'departure']),
            ],

            'locations.*.latitude' => [
                'required',
                'numeric',
                'between:-90,90',
            ],

            'locations.*.longitude' => [
                'required',
                'numeric',
                'between:-180,180',
            ],

            'locations.*.recorded_at' => [
                'required',
                'date',
            ],

            'locations.*.speed' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'locations.*.accuracy' => [
                'nullable',
                'numeric',
                'min:0',
                'max:100',
            ],

            'locations.*.heading' => [
                'nullable',
                'numeric',
                'between:0,359.99',
            ],
        ];
    }

    public function  validatedData($keys = null)
    {
        $validated = parent::validated($keys);
        unset($validated['company_id']);

        return $validated;
    }
}
