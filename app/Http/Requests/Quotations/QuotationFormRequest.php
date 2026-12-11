<?php

namespace App\Http\Requests\Quotations;

use App\Enums\QuoteItemType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Shared validation rules for submitting and revising itemized quotations (F5).
 */
abstract class QuotationFormRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'duration_hours' => ['required', 'numeric', 'min:0.5', 'max:240'],
            'valid_until' => [
                'required',
                'date',
                'after_or_equal:' . today()->toDateString(),
                'before_or_equal:' . today()->addDays(90)->toDateString(),
            ],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.type' => ['required', Rule::enum(QuoteItemType::class)],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.1', 'max:1000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:1000000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $total = collect($this->input('items', []))
                    ->sum(fn (array $item) => (float) ($item['quantity'] ?? 0) * (float) ($item['unit_price'] ?? 0));

                if ($total <= 0) {
                    $validator->errors()->add('items', 'The quotation total must be greater than BDT 0.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one line item (labour, materials or other charges).',
            'items.min' => 'Add at least one line item to your quotation.',
            'valid_until.after_or_equal' => 'Validity date must be today or a future date.',
            'items.*.description.required' => 'Each item needs a short description.',
            'items.*.quantity.min' => 'Quantity must be greater than zero.',
            'items.*.unit_price.min' => 'Unit price cannot be negative.',
        ];
    }
}
