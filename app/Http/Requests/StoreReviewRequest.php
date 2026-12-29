<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * F10: three scores from 1 to 5, an optional comment and optional photos.
 */
class StoreReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isCustomer() ?? false;
    }

    public function rules(): array
    {
        return [
            'quality_score' => ['required', 'integer', 'between:1,5'],
            'punctuality_score' => ['required', 'integer', 'between:1,5'],
            'value_score' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:'.config('thikthak.reviews.max_photos')],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('thikthak.reviews.max_photo_kb')],
        ];
    }

    public function messages(): array
    {
        return [
            'photos.max' => 'You can attach up to :max photos.',
            'photos.*.image' => 'Each photo must be an image.',
            'photos.*.mimes' => 'Photos must be JPG, PNG or WEBP.',
            'photos.*.max' => 'Each photo must be '.(config('thikthak.reviews.max_photo_kb') / 1024).' MB or smaller.',
            'photos.*.uploaded' => 'A photo could not be uploaded. It may be too large.',
        ];
    }
}
