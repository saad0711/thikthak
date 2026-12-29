<?php

namespace App\Http\Requests;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

class StorePayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The provider-only route middleware handles the role check.
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:'.config('thikthak.payouts.minimum')],
            'bkash_number' => ['required', 'string', 'regex:/^01[3-9][0-9]{8}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.min' => 'The smallest payout is '.Money::bdt(config('thikthak.payouts.minimum')).'.',
            'bkash_number.regex' => 'Enter an 11-digit bKash number, such as 01712345678.',
        ];
    }
}
