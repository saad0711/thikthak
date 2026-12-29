<?php

namespace App\Http\Requests\Disputes;

use App\Models\Dispute;
use Illuminate\Foundation\Http\FormRequest;

class StoreDisputeEvidenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Dispute $dispute */
        $dispute = $this->route('dispute');

        return $this->user()->can('addEvidence', $dispute);
    }

    public function rules(): array
    {
        $maxKb = (int) config('thikthak.disputes.max_evidence_kb', 4096);

        return [
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', "max:{$maxKb}"],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.mimes' => 'Evidence must be a JPG, PNG, WEBP image or a PDF document.',
        ];
    }
}
