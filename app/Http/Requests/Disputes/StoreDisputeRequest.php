<?php

namespace App\Http\Requests\Disputes;

use App\Models\Booking;
use App\Models\Dispute;
use Illuminate\Foundation\Http\FormRequest;

class StoreDisputeRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Booking $booking */
        $booking = $this->route('booking');

        return $this->user()->can('create', [Dispute::class, $booking]);
    }

    public function rules(): array
    {
        $maxFiles = (int) config('thikthak.disputes.max_evidence_files', 10);
        $maxKb = (int) config('thikthak.disputes.max_evidence_kb', 4096);

        return [
            'reason' => ['required', 'string', 'min:15', 'max:2000'],
            'evidence' => ['nullable', 'array', "max:{$maxFiles}"],
            'evidence.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', "max:{$maxKb}"],
            'evidence_description' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.min' => 'Please describe the issue in at least 15 characters so an admin can review it.',
            'evidence.*.mimes' => 'Evidence files must be JPG, PNG, WEBP images or PDF documents.',
        ];
    }
}
