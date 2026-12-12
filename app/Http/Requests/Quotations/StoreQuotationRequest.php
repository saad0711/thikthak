<?php

namespace App\Http\Requests\Quotations;

use App\Models\Quotation;
use App\Models\ServiceRequest;

class StoreQuotationRequest extends QuotationFormRequest
{
    public function authorize(): bool
    {
        /** @var ServiceRequest $serviceRequest */
        $serviceRequest = $this->route('serviceRequest');

        return $this->user()->can('create', [Quotation::class, $serviceRequest]);
    }
}
