<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * F10: anyone but its author (and admins, who can hide it) reports a review.
 */
class ReportReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('review')->canBeReportedBy($this->user());
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Tell us what is wrong with this review.'];
    }

    /**
     * A page shows many reviews, so each report form has its own errors.
     */
    protected function prepareForValidation(): void
    {
        $this->errorBag = 'review'.$this->route('review')->id;
    }
}
