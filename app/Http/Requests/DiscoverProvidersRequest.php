<?php

namespace App\Http\Requests;

use App\Models\Service;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters for finding providers nearby (F2). The location is either a map pin
 * (latitude + longitude) or an area from the list; the pin wins if both are sent.
 */
class DiscoverProvidersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'area' => ['nullable', Rule::in(array_keys(config('thikthak.areas')))],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
            'category' => ['nullable', 'integer', 'exists:service_categories,id'],
            'service' => ['nullable', 'integer', 'exists:services,id'],
            'view' => ['nullable', Rule::in(['list', 'map'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'area.in' => 'Choose an area from the list.',
            'lat.required_with' => 'Drop a pin on the map again.',
            'lng.required_with' => 'Drop a pin on the map again.',
        ];
    }

    /**
     * Where to search from: the pin, else the chosen area, else the customer's own
     * area from their account. Null if there's nothing to go on yet.
     *
     * @return array{latitude: float, longitude: float, label: string, area: ?string, pinned: bool}|null
     */
    public function location(): ?array
    {
        if ($this->filled(['lat', 'lng'])) {
            return [
                'latitude' => (float) $this->input('lat'),
                'longitude' => (float) $this->input('lng'),
                'label' => 'your map pin',
                'area' => null,
                'pinned' => true,
            ];
        }

        $area = $this->input('area') ?: $this->user()?->area;
        $coordinates = $area ? config("thikthak.areas.{$area}") : null;

        if (! $coordinates) {
            return null;
        }

        return [
            'latitude' => $coordinates[0],
            'longitude' => $coordinates[1],
            'label' => $area,
            'area' => $area,
            'pinned' => false,
        ];
    }

    public function service(): ?Service
    {
        return $this->filled('service') ? Service::query()->available()->find($this->integer('service')) : null;
    }

    /**
     * Invalid filters send people back to the discovery page, not to wherever they came from.
     */
    protected function getRedirectUrl(): string
    {
        return route('providers.index');
    }
}
