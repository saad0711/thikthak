<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Checks the "send message" form.
class SendMessageRequest extends FormRequest
{
    // Only the two people in the chat may send, and only while the chat is open.
    public function authorize(): bool
    {
        return $this->user()->can('send', $this->route('conversation'));
    }

    public function rules(): array
    {
        return [
            // A message needs text, a file, or both.
            'body' => ['required_without:attachment', 'nullable', 'string', 'max:2000'],
            // max is in kilobytes: 2048 KB = 2 MB.
            'attachment' => ['required_without:body', 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'body.required_without' => 'Type a message or attach a file.',
            'attachment.required_without' => 'Type a message or attach a file.',
        ];
    }
}
