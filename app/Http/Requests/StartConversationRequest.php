<?php

namespace App\Http\Requests;

use App\Models\Conversation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Checks "start a chat about a request".
class StartConversationRequest extends FormRequest
{
    // The Policy decides who may start a chat about this request.
    public function authorize(): bool
    {
        return $this->user()->can('create', [Conversation::class, $this->route('serviceRequest')]);
    }

    public function rules(): array
    {
        return [
            // A provider chats as themselves, so only a customer must choose a provider.
            // The chosen user must really be a provider.
            'provider_id' => [
                Rule::requiredIf(fn () => $this->user()->role === 'customer'),
                'integer',
                Rule::exists('users', 'id')->where('role', 'provider'),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'provider_id.required' => 'Choose which provider you want to message.',
            'provider_id.exists' => 'You can only message a provider.',
        ];
    }
}
