<?php

namespace App\Http\Requests\Bookings;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Validates moving a booking to another free slot (F7).
 */
class RescheduleBookingRequest extends FormRequest
{
    /**
     * The booking's customer, until 24 hours before the start (see BookingPolicy).
     */
    public function authorize(): Response
    {
        return Gate::inspect('reschedule', $this->route('booking'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return StoreBookingRequest::slotRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return StoreBookingRequest::slotMessages();
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i', $this->validated('date').' '.$this->validated('slot'));
    }
}
