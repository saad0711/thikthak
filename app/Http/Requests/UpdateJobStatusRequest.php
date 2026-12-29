<?php

namespace App\Http\Requests;

use App\Enums\BookingStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * F15: the provider moves a job to its next step.
 */
class UpdateJobStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isProvider() ?? false;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([
                BookingStatus::OnTheWay->value,
                BookingStatus::Arrived->value,
                BookingStatus::InProgress->value,
                BookingStatus::Completed->value,
            ])],
            'start_code' => ['nullable', 'required_if:status,'.BookingStatus::InProgress->value, 'digits:4'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'start_code.required_if' => 'Enter the 4-digit start code the customer gives you.',
            'start_code.digits' => 'The start code has 4 digits.',
        ];
    }
}
