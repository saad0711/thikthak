<?php

namespace Tests\Feature\Instant;

use App\Enums\DispatchOfferStatus;
use App\Enums\ServiceRequestMode;
use App\Enums\ServiceRequestStatus;
use App\Models\Booking;
use App\Models\DispatchOffer;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

/**
 * F6 Instant Service Booking. The clock is fixed at Saturday 5 December 2026,
 * 08:00; the customer is in Dhanmondi (23.7461, 90.3742). Batches of 3, two
 * minutes each, search rings of 3, 6, 10 and 15 km.
 */
class InstantBookingTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    private Service $service;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-05 08:00'));
        $this->service = Service::factory()->create(['name' => 'Wiring repair']);
        $this->customer = User::factory()->customer()->create(['area' => 'Dhanmondi']);
    }

    private function electrician(string $name, float $latitude, float $longitude, int $radius = 6, int $price = 700, bool $online = true): ProviderProfile
    {
        $profile = $this->makeProvider($name, $latitude, $longitude, $radius, [[$this->service, $price]]);
        $profile->update(['is_online' => $online]);

        return $profile->fresh();
    }

    private function askForHelp(): ServiceRequest
    {
        $this->actingAs($this->customer)->post(route('instant.store'), [
            'service_id' => $this->service->id,
            'area_name' => 'Dhanmondi',
            'description' => 'The lights in the kitchen keep tripping.',
        ]);

        return ServiceRequest::query()->latest('id')->firstOrFail();
    }

    /**
     * @return array<int, string> names of the providers offered the job in that round
     */
    private function offeredIn(ServiceRequest $request, int $attempt): array
    {
        return $request->dispatchOffers()->where('attempt_number', $attempt)->with('providerProfile.user')->orderBy('rank')->get()
            ->map(fn (DispatchOffer $offer) => $offer->providerProfile->user->name)->sort()->values()->all();
    }

    private function offerFor(ServiceRequest $request, ProviderProfile $provider): DispatchOffer
    {
        return $request->dispatchOffers()->where('provider_profile_id', $provider->id)->firstOrFail();
    }

    public function test_the_job_goes_to_the_nearest_online_verified_providers_who_offer_the_service(): void
    {
        $this->electrician('Near One', 23.7465, 90.3760, price: 700);
        $this->electrician('Near Two', 23.7480, 90.3720, price: 650);
        $this->electrician('Near Three', 23.7440, 90.3770, price: 800);
        $this->electrician('Farther Four', 23.7861, 90.3742, radius: 10);           // ~4.4 km: next ring
        $this->electrician('Offline Five', 23.7462, 90.3745, online: false);
        $this->makeProvider('Unverified Six', 23.7463, 90.3744, 6, [[$this->service, 500]], verified: false)->update(['is_online' => true]);
        $this->makeProvider('Plumber Seven', 23.7464, 90.3743, 6, [[Service::factory()->create(), 500]])->update(['is_online' => true]);
        $this->electrician('Short Range Eight', 23.7641, 90.3742, radius: 1);       // ~2 km away, travels 1 km

        $request = $this->askForHelp();

        $this->assertSame(ServiceRequestMode::Instant, $request->request_mode);
        $this->assertSame(ServiceRequestStatus::Open, $request->status);
        $this->assertSame(['Near One', 'Near Three', 'Near Two'], $this->offeredIn($request, 1));
        $this->assertSame('650.00', $request->budget_min);
        $this->assertSame('800.00', $request->budget_max);

        $offer = $request->dispatchOffers()->first();
        $this->assertSame(DispatchOfferStatus::Pending, $offer->status);
        $this->assertSame('2026-12-05 08:02', $offer->expires_at->format('Y-m-d H:i'));

        $this->get(route('instant.show', $request))
            ->assertOk()
            ->assertSee('Round 1: sent to 3 nearby providers');
    }

    public function test_when_nobody_answers_in_time_the_next_batch_is_tried_and_the_radius_widens(): void
    {
        $this->electrician('Near One', 23.7465, 90.3760);
        $this->electrician('Farther Two', 23.7861, 90.3742, radius: 10);

        $request = $this->askForHelp();
        $this->assertSame(['Near One'], $this->offeredIn($request, 1));

        // Two minutes pass with no answer.
        $this->travel(3)->minutes();
        $this->actingAs($this->customer)->get(route('instant.show', $request))->assertSee('Round 2');

        $this->assertSame(['Farther Two'], $this->offeredIn($request, 2));
        $this->assertSame(DispatchOfferStatus::Expired, $request->dispatchOffers()->where('attempt_number', 1)->first()->status);

        // Nobody is left anywhere: the job expires.
        $this->travel(3)->minutes();
        $this->artisan('instant:advance')->assertSuccessful();

        $this->assertSame(ServiceRequestStatus::Expired, $request->fresh()->status);
        $this->actingAs($this->customer)->get(route('instant.show', $request))->assertSee('No provider could take it right now');
    }

    public function test_the_first_provider_to_accept_gets_the_job_and_nobody_else_can(): void
    {
        $first = $this->electrician('Near One', 23.7465, 90.3760, price: 700);
        $second = $this->electrician('Near Two', 23.7480, 90.3720, price: 650);
        $request = $this->askForHelp();

        $this->actingAs($first->user)->post(route('provider.instant.accept', $this->offerFor($request, $first)))
            ->assertRedirect(route('provider.bookings.index'));

        $booking = Booking::sole();
        $this->assertTrue($booking->providerProfile->is($first));
        $this->assertSame($this->customer->id, $booking->customer_id);
        $this->assertSame('700.00', $booking->agreed_price);
        $this->assertSame('2026-12-05 08:45', $booking->scheduled_start->format('Y-m-d H:i'));
        $this->assertSame('2026-12-05 09:45', $booking->scheduled_end->format('Y-m-d H:i'));
        $this->assertTrue($booking->dispatchOffer->is($this->offerFor($request, $first)));
        $this->assertSame(ServiceRequestStatus::Assigned, $request->fresh()->status);
        $this->assertSame(DispatchOfferStatus::Closed, $this->offerFor($request, $second)->status);

        $this->actingAs($second->user)->post(route('provider.instant.accept', $this->offerFor($request, $second)))
            ->assertRedirect(route('provider.instant.index'))
            ->assertSessionHas('error', 'Another provider already accepted this job, or the customer cancelled it.');
        $this->assertSame(1, Booking::count());

        // The customer's waiting page now goes to the booking.
        $this->actingAs($this->customer)->get(route('instant.show', $request))
            ->assertRedirect(route('bookings.show', $booking))
            ->assertSessionHas('status', 'Near One accepted your job and is on the way.');
    }

    public function test_an_offer_cannot_be_accepted_after_it_expires(): void
    {
        $provider = $this->electrician('Near One', 23.7465, 90.3760);
        $request = $this->askForHelp();

        $this->travel(3)->minutes();

        $this->actingAs($provider->user)->post(route('provider.instant.accept', $this->offerFor($request, $provider)))
            ->assertSessionHas('error', 'This offer has expired, so the job went to the next providers.');
        $this->assertSame(0, Booking::count());
    }

    public function test_when_everyone_in_a_batch_declines_the_next_batch_goes_out_at_once(): void
    {
        $near = $this->electrician('Near One', 23.7465, 90.3760);
        $this->electrician('Farther Two', 23.7861, 90.3742, radius: 10);
        $request = $this->askForHelp();

        $this->actingAs($near->user)->post(route('provider.instant.decline', $this->offerFor($request, $near)))
            ->assertSessionHas('status', 'Offer declined.');

        $this->assertSame(DispatchOfferStatus::Declined, $this->offerFor($request, $near)->status);
        $this->assertSame(['Farther Two'], $this->offeredIn($request, 2));
    }

    public function test_the_customer_can_cancel_until_a_provider_accepts(): void
    {
        $provider = $this->electrician('Near One', 23.7465, 90.3760);
        $request = $this->askForHelp();

        $this->actingAs($this->customer)->post(route('instant.cancel', $request))
            ->assertSessionHas('status', 'Your instant job is cancelled. No provider will be sent.');

        $this->assertSame(ServiceRequestStatus::Cancelled, $request->fresh()->status);
        $this->assertSame(DispatchOfferStatus::Closed, $this->offerFor($request, $provider)->status);

        $this->actingAs($provider->user)->post(route('provider.instant.accept', $this->offerFor($request, $provider)))
            ->assertSessionHas('error');
        $this->assertSame(0, Booking::count());
    }

    public function test_after_a_provider_accepts_the_instant_job_cannot_be_cancelled_here(): void
    {
        $provider = $this->electrician('Near One', 23.7465, 90.3760);
        $request = $this->askForHelp();
        $this->offerFor($request, $provider)->accept();

        $this->actingAs($this->customer)->post(route('instant.cancel', $request))->assertForbidden();
        $this->assertSame(ServiceRequestStatus::Assigned, $request->fresh()->status);
    }

    public function test_providers_can_only_answer_their_own_offers(): void
    {
        $provider = $this->electrician('Near One', 23.7465, 90.3760);
        $stranger = $this->electrician('Somewhere Else', 23.8740, 90.3990);
        $request = $this->askForHelp();

        $this->actingAs($stranger->user)->post(route('provider.instant.accept', $this->offerFor($request, $provider)))->assertForbidden();
        $this->actingAs($this->customer)->post(route('provider.instant.accept', $this->offerFor($request, $provider)))->assertForbidden();
        $this->assertSame(0, Booking::count());
    }

    public function test_a_provider_busy_with_another_booking_is_skipped(): void
    {
        $busy = $this->electrician('Busy One', 23.7465, 90.3760);
        $this->electrician('Free Two', 23.7480, 90.3720);
        Booking::factory()->for($busy, 'providerProfile')->at(CarbonImmutable::parse('2026-12-05 08:30'))->create();

        $request = $this->askForHelp();

        $this->assertSame(['Free Two'], $this->offeredIn($request, 1));
    }

    public function test_with_nobody_available_no_job_is_created(): void
    {
        $this->electrician('Offline One', 23.7465, 90.3760, online: false);

        $this->actingAs($this->customer)
            ->from(route('instant.create'))
            ->post(route('instant.store'), [
                'service_id' => $this->service->id,
                'area_name' => 'Dhanmondi',
                'description' => 'The lights in the kitchen keep tripping.',
            ])
            ->assertRedirect(route('instant.create'))
            ->assertSessionHas('error');

        $this->assertSame(0, ServiceRequest::count());
    }

    public function test_the_provider_sees_the_offer_and_instant_jobs_stay_off_the_quote_job_board(): void
    {
        $provider = $this->electrician('Near One', 23.7465, 90.3760, price: 700);
        $this->askForHelp();

        $this->actingAs($provider->user)->get(route('provider.instant.index'))
            ->assertOk()
            ->assertSee('Wiring repair in Dhanmondi')
            ->assertSee('Accept job')
            ->assertSee('৳700');

        $this->actingAs($provider->user)->get(route('provider.jobs.index', ['scope' => 'all']))
            ->assertDontSee('Urgent: Wiring repair');
    }

    public function test_the_request_form_validates_and_shows_the_rules(): void
    {
        $this->actingAs($this->customer)->get(route('instant.create', ['service' => $this->service->id]))
            ->assertOk()
            ->assertSee('Get help now')
            ->assertSee('Find a provider now');

        $this->actingAs($this->customer)->post(route('instant.store'), ['service_id' => 999, 'area_name' => 'Atlantis', 'description' => 'x'])
            ->assertSessionHasErrors(['service_id', 'area_name', 'description']);
    }

    public function test_a_provider_cannot_accept_two_urgent_jobs_for_the_same_time(): void
    {
        $provider = $this->electrician('Near One', 23.7465, 90.3760);
        $first = $this->askForHelp();
        $this->customer = User::factory()->customer()->create();
        $second = $this->askForHelp();
        $backup = $this->electrician('Near Two', 23.7480, 90.3720);

        $this->actingAs($provider->user)->post(route('provider.instant.accept', $this->offerFor($first, $provider)));
        $this->post(route('provider.instant.accept', $this->offerFor($second, $provider)))
            ->assertRedirect(route('provider.instant.index'))
            ->assertSessionHas('error', 'You already have a booking at that time, so you can\'t take this job.');

        $this->assertSame(1, Booking::count());
        $this->assertSame(ServiceRequestStatus::Open, $second->fresh()->status);
        $this->assertSame(DispatchOfferStatus::Closed, $this->offerFor($second, $provider)->status);
        // Being busy isn't a refusal, so it doesn't hurt their ranking (F18).
        $this->assertSame(100.0, $provider->fresh()->acceptanceRate());
        // The customer doesn't wait: the next provider has the offer already.
        $this->assertTrue($this->offerFor($second, $backup)->isLive());
    }

    public function test_an_urgent_job_cannot_be_accepted_over_an_appointment_booked_since(): void
    {
        $provider = $this->electrician('Near One', 23.7465, 90.3760);
        $request = $this->askForHelp();
        Booking::factory()->for($provider, 'providerProfile')->at(CarbonImmutable::parse('2026-12-05 09:00'))->create();

        $this->actingAs($provider->user)->post(route('provider.instant.accept', $this->offerFor($request, $provider)))
            ->assertSessionHas('error');

        $this->assertSame(1, Booking::count());
    }

    public function test_asking_twice_for_the_same_urgent_job_keeps_one_request(): void
    {
        $this->electrician('Near One', 23.7465, 90.3760);
        $first = $this->askForHelp();
        $again = $this->askForHelp();

        $this->assertTrue($again->is($first));
        $this->assertSame(1, ServiceRequest::count());
        $this->assertSame(1, $first->dispatchOffers()->count());
        $this->get(route('instant.show', $first))->assertSee('You already have this urgent job open');

        // Once the first has run out, the customer can ask again.
        $this->travel(3)->minutes();
        $this->assertFalse($this->askForHelp()->is($first));
        $this->assertSame(ServiceRequestStatus::Expired, $first->fresh()->status);
    }
}
