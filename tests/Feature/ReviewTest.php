<?php

namespace Tests\Feature;

use App\Enums\ModerationActionType;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\ModerationAction;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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

    private function review(string $comment = 'Rude and late.'): Review
    {
        $booking = $this->booking();

        return Review::create(['booking_id' => $booking->id, 'customer_id' => $this->customer->id, 'provider_profile_id' => $this->provider->id,
            'quality_score' => 1, 'punctuality_score' => 1, 'value_score' => 1, 'comment' => $comment]);
    }

    private function report(User $user, Review $review, string $reason = 'This never happened.')
    {
        return $this->actingAs($user)->post(route('reviews.report', $review), ['reason' => $reason]);
    }

    private function moderate(User $user, Review $review, string $action, string $reason = 'Checked by the team.')
    {
        return $this->actingAs($user)->post(route('admin.reviews.moderate', $review), ['action' => $action, 'reason' => $reason]);
    }

    public function test_a_review_can_have_photos(): void
    {
        Storage::fake('public');
        $booking = $this->booking();

        $this->actingAs($this->customer)->get(route('bookings.show', $booking))
            ->assertSee('name="photos[]"', false)->assertSee('enctype="multipart/form-data"', false);
        $this->actingAs($this->customer)->post(route('bookings.reviews.store', $booking), $this->scores([
            'photos' => [UploadedFile::fake()->image('before.jpg'), UploadedFile::fake()->image('after.png')],
        ]))->assertSessionHasNoErrors();

        $photos = Review::sole()->photos;
        $this->assertCount(2, $photos);
        foreach ($photos as $photo) {
            Storage::disk('public')->assertExists($photo->path);
            $this->get(route('providers.show', $this->provider))->assertSee($photo->url());
            $this->get(route('bookings.show', $booking))->assertSee($photo->url());
        }
    }

    public function test_review_photos_are_validated(): void
    {
        Storage::fake('public');
        $booking = $this->booking();
        $photo = fn (int $kb = 10) => UploadedFile::fake()->image('photo.jpg')->size($kb);
        $send = fn (array $photos) => $this->actingAs($this->customer)->post(route('bookings.reviews.store', $booking), $this->scores(['photos' => $photos]));

        $send(array_map(fn () => $photo(), range(1, 6)))->assertSessionHasErrors('photos');
        $send([$photo(5121)])->assertSessionHasErrors('photos.0');
        $send([UploadedFile::fake()->create('virus.php', 5, 'text/x-php')])->assertSessionHasErrors('photos.0');
        $this->assertDatabaseCount('reviews', 0);

        // Boundary: 5 photos, one of exactly 5 MB.
        $send([$photo(5120), $photo(), $photo(), $photo(), $photo()])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('review_photos', 5);
    }

    public function test_a_review_is_reported_once_per_user_and_stays_visible_until_an_admin_decides(): void
    {
        $review = $this->review();
        $this->actingAs($this->provider->user)->get(route('providers.show', $this->provider))->assertSee('Report review');

        $this->report($this->provider->user, $review, '')->assertSessionHasErrorsIn('review'.$review->id, 'reason');
        $this->report($this->provider->user, $review)->assertSessionHas('status', 'Thanks, an admin will look at this review.');
        $this->report($this->provider->user, $review)->assertSessionHas('error', 'You have already reported this review.');
        $this->assertDatabaseCount('review_reports', 1);

        $this->get(route('providers.show', $this->provider))->assertSee('Rude and late.')->assertSee('You reported this review.');
    }

    public function test_guests_authors_and_admins_cannot_report_a_review(): void
    {
        $review = $this->review();

        $this->get(route('providers.show', $this->provider))->assertDontSee('Report review');
        $this->post(route('reviews.report', $review), ['reason' => 'Not logged in'])->assertRedirect(route('login'));
        $this->actingAs($this->customer)->get(route('providers.show', $this->provider))->assertDontSee('Report review');
        $this->report($this->customer, $review)->assertForbidden();
        $this->report(User::factory()->admin()->create(), $review)->assertForbidden();
        $this->assertDatabaseCount('review_reports', 0);
    }

    public function test_an_admin_hides_and_restores_a_reported_review(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Anika']);
        $review = $this->review();
        $this->report($this->provider->user, $review, 'I never worked for them.');

        $this->actingAs($admin)->get(route('admin.reviews.index'))->assertOk()
            ->assertSee('Reported (1)')->assertSee('Rude and late.')->assertSee('I never worked for them.');

        $this->moderate($admin, $review, 'hide_review', '')->assertSessionHasErrorsIn('review'.$review->id, 'reason');
        $this->moderate($admin, $review, 'hide_review', 'Fake review.')->assertSessionHas('status');

        $this->assertTrue($review->fresh()->isHidden());
        $this->assertNull($this->provider->averageRating());
        $this->get(route('providers.show', $this->provider))->assertDontSee('Rude and late.');
        $this->actingAs($this->customer)->get(route('bookings.show', $review->booking_id))->assertSee('has hidden this review');

        // It left the queue, and the decision is in the moderation log.
        $this->actingAs($admin)->get(route('admin.reviews.index'))->assertSee('Reported (0)')->assertDontSee('Rude and late.');
        $log = ModerationAction::sole();
        $this->assertSame([ModerationActionType::HideReview, $admin->id, $this->customer->id, $review->id], [$log->action, $log->admin_id, $log->user_id, $log->review_id]);
        $this->get(route('admin.moderation.index'))->assertOk()->assertSee('Review hidden')->assertSee('Fake review.');
        $this->get(route('admin.users.show', $this->customer))->assertOk()->assertSee('Review hidden');

        $this->moderate($admin, $review, 'hide_review')->assertSessionHas('error');
        $this->actingAs($admin)->get(route('admin.reviews.index', ['tab' => 'hidden']))->assertSee('Show again');
        $this->moderate($admin, $review, 'restore_review')->assertSessionHas('status');
        $this->assertSame(1.0, $this->provider->averageRating());
    }

    public function test_keeping_a_reported_review_closes_the_report(): void
    {
        $admin = User::factory()->admin()->create();
        $review = $this->review();
        $this->report($this->provider->user, $review);

        $this->moderate($admin, $review, 'keep_review')->assertSessionHas('status');

        $this->assertFalse($review->fresh()->isHidden());
        $this->assertSame(0, $review->openReports()->count());
        $this->actingAs($admin)->get(route('admin.reviews.index'))->assertSee('No reported reviews');
    }

    public function test_only_admins_moderate_reviews_and_review_actions_do_not_work_on_accounts(): void
    {
        $review = $this->review();

        foreach ([$this->customer, $this->provider->user] as $user) {
            $this->actingAs($user)->get(route('admin.reviews.index'))->assertForbidden();
            $this->moderate($user, $review, 'hide_review')->assertForbidden();
        }
        $this->assertFalse($review->fresh()->isHidden());

        $admin = User::factory()->admin()->create();
        $this->moderate($admin, $review, 'ban')->assertSessionHasErrorsIn('review'.$review->id, 'action');
        $this->actingAs($admin)->post(route('admin.users.moderate', $this->customer), ['action' => 'hide_review', 'reason' => 'Wrong form'])
            ->assertSessionHasErrors('action');
    }
}
