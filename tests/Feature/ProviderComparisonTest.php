<?php

namespace Tests\Feature;

use App\Enums\QuoteItemType;
use App\Enums\ServiceRequestStatus;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\Quotation;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProviderResponse;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

/**
 * F3 Provider Comparison: 2–4 providers side by side, from discovery (F2) or
 * from received quotes (F5), with figures from real data and the best value
 * in each row highlighted. The clock is fixed at 5 December 2026, 08:00.
 */
class ProviderComparisonTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    private Service $service;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-05 08:00'));
        $this->service = Service::factory()->create(['name' => 'Pipe leak repair']);
        $this->customer = User::factory()->customer()->create(['area' => 'Dhanmondi']);
    }

    private function provider(string $name, int $price = 900, array $attributes = []): ProviderProfile
    {
        $provider = $this->makeProvider($name, 23.7465, 90.3760, 10, [[$this->service, $price]]);
        $provider->update($attributes);

        return $provider->fresh();
    }

    private function compare(array $providers, array $extra = [])
    {
        return $this->get(route('providers.compare', [
            'providers' => implode(',', array_map(fn (ProviderProfile $p) => $p->id, $providers)),
            ...$extra,
        ]));
    }

    private function openRequest(): ServiceRequest
    {
        return ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->service->id,
            'area_name' => 'Dhanmondi',
            'status' => ServiceRequestStatus::Open,
        ]);
    }

    private function quote(ServiceRequest $request, ProviderProfile $provider, int $price): Quotation
    {
        return Quotation::submit($request, $provider, ['duration_hours' => 2, 'valid_until' => today()->addDays(5)->toDateString()], [
            ['type' => QuoteItemType::Labour->value, 'description' => 'Labour', 'quantity' => 1, 'unit_price' => $price],
        ]);
    }

    public function test_two_to_four_providers_can_be_compared(): void
    {
        $providers = [$this->provider('Ayesha Plumbing'), $this->provider('Bari Fixers'), $this->provider('Chowdhury Pipes'), $this->provider('Dina Repairs'), $this->provider('Emon Services')];

        $this->compare(array_slice($providers, 0, 2))->assertOk()->assertSee('Ayesha Plumbing')->assertSee('Bari Fixers');
        $this->compare(array_slice($providers, 0, 4))->assertOk()->assertSee('Dina Repairs');

        // Boundaries: 1 and 5 are refused; a repeated id counts once.
        // The customer goes back to discovery with a message, not to an error page.
        $message = 'Pick between 2 and 4 providers to compare.';
        foreach ([[], array_slice($providers, 0, 1), $providers, [$providers[0], $providers[0]]] as $picked) {
            $this->compare($picked)->assertRedirect(route('providers.index'))->assertSessionHas('error', $message);
        }
        $this->followingRedirects()->get(route('providers.compare'))->assertOk()->assertSee($message);
    }

    public function test_providers_customers_cannot_find_are_left_out_of_a_comparison(): void
    {
        $first = $this->provider('Ayesha Plumbing');
        $second = $this->provider('Bari Fixers');
        $unverified = $this->provider('Unverified Umar', attributes: ['verified_at' => null]);
        $deactivated = $this->provider('Deactivated Dalia');
        $deactivated->user->forceFill(['is_active' => false])->save();
        $suspended = $this->provider('Suspended Sami');
        $suspended->user->forceFill(['suspended_until' => now()->addWeek()])->save();

        foreach ([$unverified, $deactivated, $suspended] as $hidden) {
            $this->compare([$first, $second, $hidden])->assertOk()
                ->assertSee('Ayesha Plumbing')->assertSee('Bari Fixers')
                ->assertDontSee($hidden->user->name)
                ->assertSee('1 of the providers you picked');

            $this->compare([$first, $hidden])->assertRedirect(route('providers.index'))->assertSessionHas('error');
        }

        $this->get(route('providers.compare', ['providers' => $first->id.',999999']))
            ->assertRedirect(route('providers.index'))->assertSessionHas('error');
    }

    public function test_a_comparison_of_quotes_goes_back_to_the_request_when_too_few_are_left(): void
    {
        $request = $this->openRequest();
        $only = $this->provider('Ayesha Plumbing');

        $this->actingAs($this->customer);
        $this->compare([$only], ['request' => $request->id])
            ->assertRedirect(route('requests.show', $request))->assertSessionHas('error');
    }

    public function test_providers_ticked_on_the_discovery_page_are_compared(): void
    {
        $first = $this->provider('Ayesha Plumbing');
        $second = $this->provider('Bari Fixers');

        $this->actingAs($this->customer)->get(route('providers.index', ['area' => 'Dhanmondi']))
            ->assertSee('Compare selected')->assertSee('name="providers[]"', false);

        $this->get(route('providers.compare', ['providers' => [$first->id, $second->id]]))->assertOk()->assertSee('Bari Fixers');
    }

    public function test_the_price_row_is_like_for_like_and_the_best_value_is_highlighted(): void
    {
        $cheap = $this->provider('Ayesha Plumbing', 700, ['years_experience' => 2]);
        $dear = $this->provider('Bari Fixers', 1200, ['years_experience' => 9]);

        $response = $this->compare([$cheap, $dear], ['service' => $this->service->id])->assertOk()
            ->assertSee('Price for Pipe leak repair')->assertSee('৳700')->assertSee('৳1,200');

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/bg-emerald-50[^>]*>\s*৳700/', $html, 'The cheaper price is highlighted.');
        $this->assertMatchesRegularExpression('/bg-emerald-50[^>]*>\s*9 years/', $html, 'More experience is highlighted.');
        $this->assertDoesNotMatchRegularExpression('/bg-emerald-50[^>]*>\s*৳1,200/', $html);
    }

    public function test_from_received_quotes_the_customer_compares_quote_totals(): void
    {
        $request = $this->openRequest();
        $first = $this->provider('Ayesha Plumbing');
        $second = $this->provider('Bari Fixers');
        $this->quote($request, $first, 1500);
        $this->quote($request, $second, 1100);

        $this->actingAs($this->customer)->get(route('requests.show', $request))->assertSee('Compare these providers');

        $this->actingAs($this->customer)->get(route('providers.compare', ['providers' => "{$second->id},{$first->id}", 'request' => $request->id]))
            ->assertOk()->assertSee('Quote total')->assertSeeInOrder(['৳1,100', '৳1,500']);

        // Someone else's quotes stay private.
        $this->actingAs(User::factory()->customer()->create())
            ->get(route('providers.compare', ['providers' => "{$first->id},{$second->id}", 'request' => $request->id]))
            ->assertOk()->assertDontSee('Quote total')->assertDontSee('৳1,500');
    }

    public function test_ratings_and_jobs_done_come_from_real_reviews_and_bookings(): void
    {
        $rated = $this->provider('Ayesha Plumbing');
        $new = $this->provider('Bari Fixers');

        $booking = Booking::factory()->for($rated, 'providerProfile')->completed(true)->create();
        Booking::factory()->for($rated, 'providerProfile')->create();
        Review::create(['booking_id' => $booking->id, 'customer_id' => $booking->customer_id, 'provider_profile_id' => $rated->id,
            'quality_score' => 5, 'punctuality_score' => 4, 'value_score' => 3]);

        $this->compare([$rated, $new])->assertOk()
            ->assertSee('4.0/5 (1 review)')
            ->assertSee('No reviews yet')
            ->assertSeeInOrder(['Jobs completed', '1', '0']);
    }

    public function test_response_time_is_the_time_to_the_first_quote_and_ignores_revisions(): void
    {
        $quick = $this->provider('Ayesha Plumbing');
        $silent = $this->provider('Bari Fixers');
        $request = $this->openRequest();

        $this->travel(30)->minutes();
        $quote = $this->quote($request, $quick, 1000);

        $this->travel(2)->hours();
        $quote->revise(['duration_hours' => 3, 'valid_until' => today()->addDays(5)->toDateString()], [
            ['type' => QuoteItemType::Labour->value, 'description' => 'Labour', 'quantity' => 1, 'unit_price' => 900],
        ]);

        $this->assertSame(1800, $quick->averageResponseSeconds());
        $this->assertDatabaseCount('service_request_provider_responses', 1);

        $this->compare([$quick, $silent])->assertOk()
            ->assertSee('30 min')
            ->assertSee('Not enough response data yet.');
    }

    public function test_answering_an_instant_job_offer_counts_as_a_response(): void
    {
        $provider = $this->provider('Ayesha Plumbing', attributes: ['is_online' => true]);

        $this->actingAs($this->customer)->post(route('instant.store'), [
            'service_id' => $this->service->id,
            'area_name' => 'Dhanmondi',
            'description' => 'Water is leaking under the sink.',
        ]);
        $offer = ServiceRequest::query()->latest('id')->firstOrFail()->dispatchOffers()->where('provider_profile_id', $provider->id)->firstOrFail();

        $this->travel(90)->seconds(); // offers expire after 2 minutes
        $this->actingAs($provider->user)->post(route('provider.instant.accept', $offer));

        $this->assertSame(90, $provider->fresh()->averageResponseSeconds());
        $this->assertSame('2 min', $provider->fresh()->averageResponseTimeLabel());
    }

    public function test_the_response_time_record_cannot_be_written_by_a_customer(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('provider.requests.respond'));

        $request = $this->openRequest();
        $this->actingAs($this->customer)->post(route('provider.quotations.store', $request), [])->assertForbidden();

        $this->assertSame(0, ServiceRequestProviderResponse::count());
    }
}
