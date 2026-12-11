<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

/**
 * F10 Ratings & Reviews: one review per completed, confirmed and paid booking,
 * one reply from the provider, and an average rating worked out from reviews.
 */
class ReviewTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    private ProviderProfile $provider;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-05 08:00'));

        $service = Service::factory()->create(['name' => 'Pipe leak repair']);
        $this->provider = $this->makeProvider('Mirpur Plumber', 23.8069, 90.3687, 10, [[$service, 900]]);
        $this->customer = User::factory()->customer()->create(['name' => 'Nadia Rahman']);
    }

    private function booking(bool $confirmed = true, bool $paid = true): Booking
    {
        $booking = Booking::factory()->for($this->provider, 'providerProfile')->completed($confirmed)
            ->create(['customer_id' => $this->customer->id, 'agreed_price' => 900]);

        if ($paid) {
            Payment::initiate($booking, PaymentMethod::Cash)->markPaid();
        }

        return $booking->fresh();
    }

    private function scores(array $overrides = []): array
    {
        return ['quality_score' => 5, 'punctuality_score' => 4, 'value_score' => 3, 'comment' => 'Fixed the leak quickly.', ...$overrides];
    }

    public function test_the_customer_reviews_a_completed_confirmed_paid_booking(): void
    {
        $booking = $this->booking();

        $this->actingAs($this->customer)->get(route('bookings.show', $booking))->assertSee('Rate Mirpur Plumber');

        $this->actingAs($this->customer)->post(route('bookings.reviews.store', $booking), $this->scores())
            ->assertRedirect(route('bookings.show', $booking))
            ->assertSessionHas('status', 'Thanks, your review is posted.');

        $review = Review::sole();
        $this->assertSame($this->provider->id, $review->provider_profile_id);
        $this->assertSame(4.0, $review->overallScore());
        $this->assertSame(4.0, $this->provider->averageRating());

        $this->get(route('providers.show', $this->provider))
            ->assertSee('4.0/5 from 1 review')
            ->assertSee('Fixed the leak quickly.')
            ->assertSeeInOrder(['Quality 5.0', 'Punctuality 4.0', 'Value 3.0']);
    }

    public function test_the_average_rating_is_recalculated_with_each_review(): void
    {
        $this->actingAs($this->customer)->post(route('bookings.reviews.store', $this->booking()), $this->scores(['quality_score' => 5, 'punctuality_score' => 5, 'value_score' => 5]));
        $this->assertSame(5.0, $this->provider->averageRating());

        $this->actingAs($this->customer)->post(route('bookings.reviews.store', $this->booking()), $this->scores(['quality_score' => 2, 'punctuality_score' => 2, 'value_score' => 2]));
        $this->assertSame(3.5, $this->provider->averageRating());
    }

    public function test_a_booking_must_be_confirmed_and_paid_before_it_can_be_reviewed(): void
    {
        $unpaid = $this->booking(paid: false);
        $unconfirmed = $this->booking(confirmed: false);
        $notDone = Booking::factory()->for($this->provider, 'providerProfile')->create(['customer_id' => $this->customer->id]);

        foreach ([$unpaid, $unconfirmed, $notDone] as $booking) {
            $this->actingAs($this->customer)->post(route('bookings.reviews.store', $booking), $this->scores())->assertForbidden();
        }

        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_a_booking_can_be_reviewed_only_once(): void
    {
        $booking = $this->booking();

        $this->actingAs($this->customer)->post(route('bookings.reviews.store', $booking), $this->scores());
        $this->actingAs($this->customer)->post(route('bookings.reviews.store', $booking), $this->scores(['quality_score' => 1]))
            ->assertSessionHas('error', 'You have already reviewed this booking.');

        $this->assertDatabaseCount('reviews', 1);
        $this->actingAs($this->customer)->get(route('bookings.show', $booking))->assertSee('Your review')->assertDontSee('Rate Mirpur Plumber');
    }

    public function test_scores_must_be_whole_numbers_from_one_to_five(): void
    {
        $booking = $this->booking();

        $this->actingAs($this->customer)->post(route('bookings.reviews.store', $booking), $this->scores(['quality_score' => 0, 'punctuality_score' => 6, 'value_score' => 'great']))
            ->assertSessionHasErrors(['quality_score', 'punctuality_score', 'value_score']);
        $this->actingAs($this->customer)->post(route('bookings.reviews.store', $booking), $this->scores(['comment' => str_repeat('a', 2001)]))
            ->assertSessionHasErrors('comment');
        $this->assertDatabaseCount('reviews', 0);

        // Boundaries: 1 and 5 are allowed, and the comment is optional.
        $this->actingAs($this->customer)->post(route('bookings.reviews.store', $booking), ['quality_score' => 1, 'punctuality_score' => 5, 'value_score' => 1])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('reviews', 1);
    }

    public function test_only_the_bookings_customer_can_review_it(): void
    {
        $booking = $this->booking();

        $this->actingAs(User::factory()->customer()->create())->post(route('bookings.reviews.store', $booking), $this->scores())->assertForbidden();
        $this->actingAs($this->provider->user)->post(route('bookings.reviews.store', $booking), $this->scores())->assertForbidden();
        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_the_provider_replies_once_to_a_review_of_their_own_work(): void
    {
        $this->actingAs($this->customer)->post(route('bookings.reviews.store', $this->booking()), $this->scores());
        $review = Review::sole();

        $this->actingAs($this->provider->user)->get(route('providers.show', $this->provider))->assertSee('Post reply');

        $other = $this->makeProvider('Other Plumber', 23.8, 90.36, 10);
        $this->actingAs($other->user)->post(route('provider.reviews.reply', $review), ['provider_reply' => 'Not mine'])->assertForbidden();

        $this->actingAs($this->provider->user)->post(route('provider.reviews.reply', $review), ['provider_reply' => 'Thank you, Nadia!'])
            ->assertSessionHas('status', 'Your reply is posted.');
        $this->actingAs($this->provider->user)->post(route('provider.reviews.reply', $review), ['provider_reply' => 'Edited reply'])->assertForbidden();

        $this->assertSame('Thank you, Nadia!', $review->fresh()->provider_reply);
        $this->get(route('providers.show', $this->provider))->assertSee('Reply from Mirpur Plumber:')->assertSee('Thank you, Nadia!');
    }

    public function test_hidden_reviews_are_not_shown_or_counted(): void
    {
        $this->actingAs($this->customer)->post(route('bookings.reviews.store', $this->booking()), $this->scores(['comment' => 'Visible one', 'quality_score' => 5, 'punctuality_score' => 5, 'value_score' => 5]));
        $this->actingAs($this->customer)->post(route('bookings.reviews.store', $this->booking()), $this->scores(['comment' => 'Hidden one', 'quality_score' => 1, 'punctuality_score' => 1, 'value_score' => 1]));
        Review::where('comment', 'Hidden one')->update(['moderation_status' => Review::HIDDEN]);

        $this->assertSame(5.0, $this->provider->averageRating());
        $this->get(route('providers.show', $this->provider))
            ->assertSee('Visible one')->assertDontSee('Hidden one')->assertSee('5.0/5 from 1 review');
    }
}
