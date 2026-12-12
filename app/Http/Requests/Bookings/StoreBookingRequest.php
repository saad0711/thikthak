<?php

namespace App\Http\Requests\Bookings;

use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Support\GeoDistance;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates a customer booking one of a provider's free slots (F7).
 * Whether the slot is still free is checked later, under a lock, by BookingScheduler.
 */
class StoreBookingRequest extends FormRequest
{
    /**
     * Customers only, and only providers taking bookings (see BookingPolicy::create).
     */
    public function authorize(): Response
    {
        return Gate::inspect('create', [Booking::class, $this->provider()]);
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
                    if (! $this->provider()->services()->available()->whereKey($value)->exists()) {
                        $fail('Choose one of this provider\'s services.');
                    }
                },
            ],
            ...static::slotRules(),
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'area_name' => ['required', Rule::in(array_keys(config('thikthak.areas')))],
        ];
    }

    /**
     * The day and time, shared with rescheduling.
     *
     * @return array<string, mixed>
     */
    public static function slotRules(): array
    {
        return [
            'date' => [
                'required', 'date_format:Y-m-d',
                'after_or_equal:'.today()->toDateString(),
                'before_or_equal:'.today()->addDays(config('thikthak.bookings.max_days_ahead'))->toDateString(),
            ],
            'slot' => ['required', 'date_format:H:i'],
        ];
    }

    /**
     * Business rule: the job's area has to be inside the provider's service radius.
     *
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->has('area_name')) {
                    return;
                }

                $area = $this->input('area_name');
                [$latitude, $longitude] = config("thikthak.areas.{$area}");
                $provider = $this->provider();

                if (! $provider->covers($latitude, $longitude)) {
                    $validator->errors()->add('area_name', sprintf(
                        '%s is %s from this provider, outside the %d km they travel.',
                        $area,
                        GeoDistance::label($provider->distanceTo($latitude, $longitude)),
                        $provider->radius_km,
                    ));
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return static::slotMessages();
    }

    /**
     * @return array<string, string>
     */
    public static function slotMessages(): array
    {
        return [
            'date.after_or_equal' => 'Pick today or a later day.',
            'date.before_or_equal' => 'You can book up to '.config('thikthak.bookings.max_days_ahead').' days ahead.',
            'slot.required' => 'Pick a time.',
        ];
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i', $this->validated('date').' '.$this->validated('slot'));
    }

    private function provider(): ProviderProfile
    {
        return $this->route('providerProfile');
    }
}
