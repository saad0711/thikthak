<?php

namespace App\Http\Requests\Quotations;

use App\Models\Quotation;

class UpdateQuotationRequest extends QuotationFormRequest
{
    public function authorize(): bool
    {
        /** @var Quotation $quotation */
        $quotation = $this->route('quotation');

        return $this->user()->can('update', $quotation);
    }
}
