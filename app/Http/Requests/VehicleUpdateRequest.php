<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class VehicleUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }


    public function rules(): array
    {
        $vehicleId = $this->route('vehicle');

        return [
            'plate_number' => ['sometimes', 'string', 'max:20', Rule::unique('vehicles', 'plate_number')->where('company_id', $this->user()?->company_id)->ignore($vehicleId)],
            'type' => ['sometimes', 'string', Rule::in(['truck', 'van', 'car', 'motorcycle'])],
            'model' => ['sometimes', 'string', 'max:100'],
            'year' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:' . (date('Y') + 1)],
            'driver_id' => [
                'sometimes',
                'nullable',
                'string',
                Rule::exists('users', 'id')->where(function ($query) {
                    $query->where('company_id', $this->user()?->company_id)
                        ->where('role', 'driver');
                }),
                Rule::unique('vehicles', 'user_id')->ignore($vehicleId, 'id'),
            ],
        ];
    }

    public function validatedData($keys = null)
    {
        $validated = parent::validated($keys);
        unset($validated['company_id']);

        return $validated;
    }
}
