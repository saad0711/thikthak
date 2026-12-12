<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isProvider() ?? false;
    }

    public function rules(): array
    {
        return [
            'nid_number' => ['required', 'regex:/^(?:\\d{10}|\\d{13}|\\d{17})$/'],
            'nid_front' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'nid_back' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'extra_document' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
        ];
    }
}
