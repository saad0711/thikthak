<?php

namespace App\Http\Requests;

use App\Models\PromoCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * F9: the admin creates or edits a promo code.
 */
class PromoCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('promo_codes', 'code')->ignore($this->route('promoCode'))],
            'discount_type' => ['required', Rule::in([PromoCode::PERCENTAGE, PromoCode::FIXED])],
            'discount_value' => ['required', 'numeric', 'gt:0', Rule::when($this->input('discount_type') === PromoCode::PERCENTAGE, ['max:100'])],
            'min_order_amount' => ['required', 'numeric', 'min:0'],
            'max_discount' => ['nullable', 'numeric', 'gt:0'],
            'starts_at' => ['required', 'date'],
            'expires_at' => ['required', 'date', 'after:starts_at'],
            'service_category_id' => ['nullable', 'exists:service_categories,id'],
            'total_usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_user_usage_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'Use capital letters, numbers, dashes and underscores only.',
            'discount_value.max' => 'A percentage discount can be at most 100%.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => PromoCode::normalise((string) $this->input('code')),
            'is_active' => $this->boolean('is_active'),
        ]);
    }
}
