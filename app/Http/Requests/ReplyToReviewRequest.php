<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * F10: the provider's one reply to a review.
 */
class ReplyToReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isProvider() ?? false;
    }

    public function rules(): array
    {
        return [
            'provider_reply' => ['required', 'string', 'max:1000'],
        ];
    }
}
