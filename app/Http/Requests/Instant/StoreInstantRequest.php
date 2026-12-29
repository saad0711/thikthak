<?php

namespace App\Http\Requests\Instant;

use App\Models\Service;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * F6: an urgent job. No budget or deadline: the job is for now, and the
 * provider who accepts sets the price from their price list.
 */
class StoreInstantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isCustomer() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'service_id' => [
                'required', 'integer',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (! Service::query()->available()->whereKey($value)->exists()) {
                        $fail('Choose a service from the catalog.');
                    }
                },
            ],
            'area_name' => ['required', Rule::in(array_keys(config('thikthak.areas')))],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['service_id' => 'service', 'area_name' => 'area'];
    }

    public function service(): Service
    {
        return Service::findOrFail($this->integer('service_id'));
    }
}
