<?php

namespace App\Http\Requests\Admin;

use App\Enums\ModerationActionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * F10: an admin keeps, hides or restores a review, always with a reason.
 */
class ModerateReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::enum(ModerationActionType::class)->only(ModerationActionType::forReviews())],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['reason.required' => 'Give a reason. It goes in the moderation log.'];
    }

    public function action(): ModerationActionType
    {
        return ModerationActionType::from($this->string('action')->toString());
    }

    /**
     * The page lists many reviews, so each form has its own errors.
     */
    protected function prepareForValidation(): void
    {
        $this->errorBag = 'review'.$this->route('review')->id;
    }
}
