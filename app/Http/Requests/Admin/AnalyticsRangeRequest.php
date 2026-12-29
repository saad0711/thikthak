<?php

namespace App\Http\Requests\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * F20: the analytics date range. Defaults to the last 30 days; at most a year.
 */
class AnalyticsRangeRequest extends FormRequest
{
    public const MAX_DAYS = 366;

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
            'from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:to'],
            'to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'to' => $this->input('to') ?: today()->toDateString(),
            'from' => $this->input('from') ?: today()->subDays(29)->toDateString(),
        ]);
    }

    public function after(): array
    {
        return [
            function ($validator) {
                if ($validator->errors()->isEmpty() && $this->from()->diffInDays($this->to()) >= self::MAX_DAYS) {
                    $validator->errors()->add('from', 'Pick a range of at most a year.');
                }
            },
        ];
    }

    public function from(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->input('from'));
    }

    public function to(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->input('to'));
    }

    protected function getRedirectUrl(): string
    {
        return route('admin.analytics');
    }
}
