<?php

namespace App\Http\Controllers;

use App\Enums\QuotationStatus;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * F3 Provider Comparison: 2–4 providers side by side.
 *
 * The customer picks them on the discovery page (F2) or from the quotes on
 * their request (F5). The price row is like for like: each provider's quote
 * on that request, or each provider's own price for the chosen service.
 * The best value in each row is highlighted.
 */
class ProviderComparisonController extends Controller
{
    public const MIN = 2;

    public const MAX = 4;

    private const SLOT_SEARCH_DAYS = 14;

    public function show(Request $request): View|RedirectResponse
    {
        $ids = $this->selectedIds($request);
        $serviceRequest = $this->ownedRequest($request);

        if (count($ids) < self::MIN || count($ids) > self::MAX) {
            return $this->pickAgain($serviceRequest, 'Pick between '.self::MIN.' and '.self::MAX.' providers to compare.');
        }

        // Only providers customers can find (F2): verified, active and not suspended.
        $providers = ProviderProfile::query()
            ->discoverable()
            ->with([
                'user',
                'services',
                'workingHours',
                'daysOff',
                'serviceRequestResponses' => fn ($query) => $query->whereNotNull('first_responded_at'),
            ])
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(fn (ProviderProfile $provider) => array_search($provider->id, $ids))
            ->values();

        if ($providers->count() < self::MIN) {
            return $this->pickAgain($serviceRequest, 'Some of those providers aren\'t available right now. Pick at least '.self::MIN.' available providers to compare.');
        }

        $unavailable = count($ids) - $providers->count();
        $service = $serviceRequest?->service ?? Service::find($request->integer('service') ?: null);

        $rows = $this->rows($providers, $serviceRequest, $service);

        return view('providers.compare', compact('providers', 'rows', 'service', 'serviceRequest', 'unavailable'));
    }

    /**
     * Back to where the providers are picked: the customer's request, or discovery.
     */
    private function pickAgain(?ServiceRequest $serviceRequest, string $message): RedirectResponse
    {
        return ($serviceRequest
            ? redirect()->route('requests.show', $serviceRequest)
            : redirect()->route('providers.index'))->with('error', $message);
    }

    /**
     * Provider ids from ?providers=1,2,3 or ?providers[]=1&providers[]=2.
     *
     * @return array<int, int>
     */
    private function selectedIds(Request $request): array
    {
        $input = $request->query('providers', []);
        $values = is_array($input) ? $input : explode(',', (string) $input);

        return array_values(array_unique(array_filter(array_map('intval', $values))));
    }

    /**
     * Quotes are private, so the request only counts if it is the customer's own.
     */
    private function ownedRequest(Request $request): ?ServiceRequest
    {
        $serviceRequest = ServiceRequest::with(['service', 'quotations.items'])->find($request->integer('request') ?: null);

        return $serviceRequest && $request->user()?->id === $serviceRequest->customer_id ? $serviceRequest : null;
    }

    /**
     * Each row: a label, and per provider a display value plus a number to
     * compare on. 'best' is 'max' or 'min' for rows where one value is better.
     *
     * @param  Collection<int, ProviderProfile>  $providers
     * @return array<int, array{label: string, best: ?string, cells: array<int, array{text: string, value: float|int|null}>}>
     */
    private function rows(Collection $providers, ?ServiceRequest $serviceRequest, ?Service $service): array
    {
        $cells = fn (callable $fn) => $providers->mapWithKeys(fn (ProviderProfile $provider) => [$provider->id => $fn($provider)])->all();

        $rows = [];

        if ($serviceRequest) {
            $rows[] = ['label' => 'Quote total', 'best' => 'min', 'cells' => $cells(function (ProviderProfile $provider) use ($serviceRequest) {
                $quote = $serviceRequest->quotations
                    ->where('provider_profile_id', $provider->id)
                    ->whereIn('status', [QuotationStatus::Pending, QuotationStatus::Accepted])
                    ->sortByDesc('id')
                    ->first();

                return $quote ? ['text' => $quote->totalLabel(), 'value' => $quote->total()] : ['text' => 'No quote', 'value' => null];
            })];
        } elseif ($service) {
            $rows[] = ['label' => 'Price for '.$service->name, 'best' => 'min', 'cells' => $cells(function (ProviderProfile $provider) use ($service) {
                $price = $provider->priceFor($service);

                return $price !== null ? ['text' => Money::bdt($price), 'value' => (float) $price] : ['text' => 'Does not offer it', 'value' => null];
            })];
        }

        $rows[] = ['label' => 'Average rating', 'best' => 'max', 'cells' => $cells(function (ProviderProfile $provider) {
            $rating = $provider->averageRating();
            $count = $provider->visibleReviews()->count();

            return $rating !== null
                ? ['text' => number_format($rating, 1).'/5 ('.$count.' '.str('review')->plural($count).')', 'value' => $rating]
                : ['text' => 'No reviews yet', 'value' => null];
        })];

        $rows[] = ['label' => 'Jobs completed', 'best' => 'max', 'cells' => $cells(fn (ProviderProfile $provider) => [
            'text' => (string) ($count = $provider->completedJobsCount()),
            'value' => $count,
        ])];

        $rows[] = ['label' => 'Experience', 'best' => 'max', 'cells' => $cells(fn (ProviderProfile $provider) => $provider->years_experience !== null
            ? ['text' => $provider->years_experience.' '.str('year')->plural($provider->years_experience), 'value' => $provider->years_experience]
            : ['text' => 'Not listed', 'value' => null])];

        $rows[] = ['label' => 'Average response time', 'best' => 'min', 'cells' => $cells(fn (ProviderProfile $provider) => [
            'text' => $provider->averageResponseTimeLabel() ?? 'Not enough response data yet.',
            'value' => $provider->averageResponseSeconds(),
        ])];

        $rows[] = ['label' => 'Next free slot', 'best' => 'min', 'cells' => $cells(function (ProviderProfile $provider) {
            $slot = $this->nextSlot($provider);

            return $slot
                ? ['text' => $slot->format('D j M, g:i a'), 'value' => $slot->getTimestamp()]
                : ['text' => 'None in the next '.self::SLOT_SEARCH_DAYS.' days', 'value' => null];
        })];

        $rows[] = ['label' => 'Verification', 'best' => null, 'cells' => $cells(fn (ProviderProfile $provider) => [
            'text' => $provider->isVerified() ? 'Verified' : 'Not verified',
            'value' => null,
        ])];

        return array_map(fn (array $row) => $this->markBest($row), $rows);
    }

    /**
     * Flag the best cell(s) in a row. Ties are all highlighted; a row where
     * every provider has the same value has no winner.
     */
    private function markBest(array $row): array
    {
        $values = collect($row['cells'])->pluck('value')->filter(fn ($value) => $value !== null);

        $best = match (true) {
            $row['best'] === null, $values->unique()->count() < 2 && $values->count() === count($row['cells']) => null,
            $values->isEmpty() => null,
            $row['best'] === 'max' => $values->max(),
            default => $values->min(),
        };

        foreach ($row['cells'] as $id => $cell) {
            $row['cells'][$id]['best'] = $best !== null && $cell['value'] !== null && $cell['value'] == $best;
        }

        return $row;
    }

    /**
     * The earliest free slot in the next 14 days, taking existing bookings into account.
     */
    private function nextSlot(ProviderProfile $provider): ?CarbonImmutable
    {
        for ($offset = 0; $offset < self::SLOT_SEARCH_DAYS; $offset++) {
            $date = CarbonImmutable::today()->addDays($offset);

            foreach ($provider->availableSlots($date) as $time) {
                $slot = CarbonImmutable::parse($date->toDateString().' '.$time);
                if ($slot->isFuture()) {
                    return $slot;
                }
            }
        }

        return null;
    }
}
