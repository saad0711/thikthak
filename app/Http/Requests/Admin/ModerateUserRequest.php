<?php

namespace App\Http\Requests\Admin;

use App\Enums\ModerationActionType;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * F20: suspend (for some days), ban or reinstate a user, always with a reason.
 */
class ModerateUserRequest extends FormRequest
{
    /** How long a suspension can last, in days. */
    public const SUSPENSION_DAYS = [1, 3, 7, 14, 30];

    public function authorize(): Response
    {
        return Gate::inspect('moderate', $this->route('user'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::enum(ModerationActionType::class)->only(ModerationActionType::forUsers())],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'days' => ['required_if:action,suspend', 'nullable', 'integer', Rule::in(self::SUSPENSION_DAYS)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Give a reason. It is logged and shown to the user.',
            'days.required_if' => 'Choose how long the suspension lasts.',
        ];
    }

    public function action(): ModerationActionType
    {
        return ModerationActionType::from($this->string('action')->toString());
    }
}
