<?php
namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;
class ApplyPromoCodeRequest extends FormRequest { public function authorize(): bool { return $this->user()?->isCustomer() ?? false; } public function rules(): array { return ['code'=>['required','string','max:40']]; } }
