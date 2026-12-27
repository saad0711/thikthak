<?php

namespace App\Http\Requests;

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
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'bkash_number' => ['required', 'string', 'regex:/^01[3-9][0-9]{8}$/'],
        ];
    }
}
