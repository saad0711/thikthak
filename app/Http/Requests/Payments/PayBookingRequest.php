<?php

namespace App\Http\Requests\Payments;

use App\Enums\PaymentMethod;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * F8: the customer chooses to pay online or in cash.
 */
class PayBookingRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('create', [\App\Models\Payment::class, $this->route('booking')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', Rule::enum(PaymentMethod::class)->only([PaymentMethod::Online, PaymentMethod::Cash])],
        ];
    }

    public function paymentMethod(): PaymentMethod
    {
        return PaymentMethod::from($this->string('method')->toString());
    }
}
