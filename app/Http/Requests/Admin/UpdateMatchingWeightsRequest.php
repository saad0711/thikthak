<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * F18: Validates the admin's smart matching weight configuration.
 */
class UpdateMatchingWeightsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'distance_weight' => ['required', 'numeric', 'min:0', 'max:1'],
            'rating_weight' => ['required', 'numeric', 'min:0', 'max:1'],
            'acceptance_weight' => ['required', 'numeric', 'min:0', 'max:1'],
            'response_weight' => ['required', 'numeric', 'min:0', 'max:1'],
            'reliability_weight' => ['required', 'numeric', 'min:0', 'max:1'],
            'workload_weight' => ['required', 'numeric', 'min:0', 'max:1'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $sum = (float) $this->input('distance_weight')
                    + (float) $this->input('rating_weight')
                    + (float) $this->input('acceptance_weight')
                    + (float) $this->input('response_weight')
                    + (float) $this->input('reliability_weight')
                    + (float) $this->input('workload_weight');

                if ($sum <= 0) {
                    $validator->errors()->add('distance_weight', 'At least one matching weight must be greater than zero.');
                }
            },
        ];
    }
}
