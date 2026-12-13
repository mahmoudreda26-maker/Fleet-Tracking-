<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TrackingSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $action = $this->route()?->getActionMethod();

        $rules = [
            'session_id' => [
                'sometimes',
                'string',
                'uuid',
                Rule::exists('tracking_sessions', 'id'),
            ],
            'tracking_instance_id' => [
                'sometimes',
                'string',
            ],
            'instance_secret' => [
                'sometimes',
                'string',
            ],
            'ended_at' => [
                'sometimes',
                'string',
                'date',
            ],
            'end_request_id' => [
                'sometimes',
                'string',
                'max:255',
            ],
        ];

        if ($action === 'end') {
            $rules['session_id'] = [
                'required',
                'string',
                'uuid',
                Rule::exists('tracking_sessions', 'id'),
            ];
            $rules['end_request_id'] = [
                'required',
                'string',
                'max:255',
            ];
            $rules['tracking_instance_id'] = [
                'required',
                'string',
            ];
            $rules['instance_secret'] = [
                'required',
                'string',
            ];
            $rules['ended_at'] = [
                'required',
                'string',
                'date',
            ];
        }

        if ($action === 'recover') {
            $rules['new_tracking_instance_id'] = [
                'required',
                'string',
            ];
            $rules['new_instance_secret'] = [
                'required',
                'string',
            ];
        }

        return $rules;
    }

    public function validatedData($keys = null)
    {
        $validated = parent::validated($keys);
        unset($validated['company_id']);

        return $validated;
    }
}
