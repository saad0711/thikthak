<?php
namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;
class UpdateJobStatusRequest extends FormRequest { public function authorize(): bool { return $this->user()?->isProvider() ?? false; } public function rules(): array { return ['status' => ['required', 'in:on_the_way,arrived,in_progress,completed'], 'start_code' => ['nullable', 'digits:4'], 'note' => ['nullable', 'string', 'max:500']]; } }
