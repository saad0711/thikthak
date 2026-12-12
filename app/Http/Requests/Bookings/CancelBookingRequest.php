<?php

namespace App\Http\Requests\Bookings;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Validates cancelling a booking (F7), by its customer or its provider.
 */
class CancelBookingRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('cancel', $this->route('booking'));
    }

    /**
     * Providers must say why, because it affects the customer and their own
     * reliability score. For customers the reason is optional.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cancel_reason' => $this->user()->isProvider()
                ? ['required', 'string', 'min:5', 'max:500']
                : ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cancel_reason.required' => 'Tell the customer why you are cancelling.',
        ];
    }
}
