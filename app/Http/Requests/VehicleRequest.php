<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class VehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $vehicleId = $this->route('vehicle');

        return [
            'driver_id' => [
                'nullable',
                Rule::exists('users', 'id')->where(function ($query) {
                    $query->where('company_id', $this->user()?->company_id)
                        ->where('role', 'driver');
                }),
            ],
            'plate_number' => ['required','string','max:20',
                Rule::unique('vehicles', 'plate_number')->where('company_id', $this->user()?->company_id)->ignore($vehicleId),
            ],
            'model' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', Rule::in(['truck', 'van', 'car', 'motorcycle'])],
            'status' => ['nullable', 'string', Rule::in(['idle', 'active', 'offline'])],
            'year' => ['required', 'integer', 'min:1900', 'max:' . (date('Y') + 1)],
        ];
    }

    public function validatedData($keys = null)
    {
        $validated = parent::validated($keys);
        unset($validated['company_id']);

        return $validated;
    }
}
