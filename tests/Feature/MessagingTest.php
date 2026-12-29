<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ProviderProfile;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Tests for F12 (In-App Messaging).
// Groups: starting a chat, opening a chat, sending, hidden contact details,
// read-only chats, polling, inbox, attachments.
class MessagingTest extends TestCase
{
    // RefreshDatabase: every test starts with an empty, temporary database.
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Attachments go to a fake private disk, so no real files are created.
        Storage::fake('local');

        // The tests do not need the compiled CSS/JS, so skip the Vite files.
        $this->withoutVite();
    }

    // =====================================================================
    // Helpers (small functions the tests reuse)
    // =====================================================================

    private function makeCustomer(array $extra = []): User
    {
        return User::factory()->create(array_merge(['role' => 'customer'], $extra));
    }

    private function makeProvider(array $extra = []): User
    {
        return User::factory()->create(array_merge(['role' => 'provider'], $extra));
    }

    // >>> ADJUST THIS ONE FUNCTION <<<
    // It must create a service request like your F4 tests do (F4 owns that table).
    // Open F4's test file in tests/Feature and copy how it creates a request.
    // It needs to set the owner (customer_id) and the status.
    private function makeServiceRequest(User $customer, string $status = 'open'): ServiceRequest
    {
        return ServiceRequest::factory()->create([
            'customer_id' => $customer->id,
            'status' => $status,
        ]);
    }

    // A ready chat: a new customer, a new provider and a request between them.
    private function makeChat(string $requestStatus = 'open', array $customerExtra = [], array $providerExtra = []): Conversation
    {
        $customer = $this->makeCustomer($customerExtra);
        $provider = $this->makeProvider($providerExtra);
        $serviceRequest = $this->makeServiceRequest($customer, $requestStatus);

        return Conversation::create([
            'service_request_id' => $serviceRequest->id,
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
        ]);
    }

    // A real booking (F5 / F7) for this chat's request and provider, linked to the chat.
    private function attachBooking(Conversation $chat, string $status): void
    {
        $profile = ProviderProfile::firstOrCreate(['user_id' => $chat->provider_id]);

        $booking = Booking::factory()
            ->for($chat->serviceRequest)
            ->for($profile, 'providerProfile')
            ->create(['status' => $status]);

        $chat->update(['booking_id' => $booking->id]);
    }

    // =====================================================================
    // 1. Starting a chat
    // =====================================================================

    public function test_guest_is_sent_to_login_when_opening_the_inbox(): void
    {
        $this->get(route('conversations.index'))->assertRedirect(route('login'));
    }

    public function test_provider_can_start_a_chat_about_an_open_request(): void
    {
        $customer = $this->makeCustomer();
        $provider = $this->makeProvider();
        $serviceRequest = $this->makeServiceRequest($customer);

        $response = $this->actingAs($provider)->post(route('conversations.store', $serviceRequest));

        $conversation = Conversation::first();
        $response->assertRedirect(route('conversations.show', $conversation));
        $this->assertEquals($customer->id, $conversation->customer_id);
        $this->assertEquals($provider->id, $conversation->provider_id);
    }

    public function test_starting_the_same_chat_twice_does_not_make_a_second_one(): void
    {
        $provider = $this->makeProvider();
        $serviceRequest = $this->makeServiceRequest($this->makeCustomer());

        $this->actingAs($provider)->post(route('conversations.store', $serviceRequest));
        $this->actingAs($provider)->post(route('conversations.store', $serviceRequest));

        $this->assertDatabaseCount('conversations', 1);
    }

    public function test_customer_can_start_a_chat_with_a_chosen_provider_on_their_own_request(): void
    {
        $customer = $this->makeCustomer();
        $provider = $this->makeProvider();
        $serviceRequest = $this->makeServiceRequest($customer);

        $this->actingAs($customer)
            ->post(route('conversations.store', $serviceRequest), ['provider_id' => $provider->id])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('conversations', [
            'service_request_id' => $serviceRequest->id,
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
        ]);
    }

    public function test_customer_must_choose_a_provider(): void
    {
        $customer = $this->makeCustomer();
        $serviceRequest = $this->makeServiceRequest($customer);

        $this->actingAs($customer)
            ->post(route('conversations.store', $serviceRequest))
            ->assertSessionHasErrors('provider_id');

        $this->assertDatabaseCount('conversations', 0);
    }

    public function test_customer_cannot_chat_with_a_user_who_is_not_a_provider(): void
    {
        $customer = $this->makeCustomer();
        $anotherCustomer = $this->makeCustomer();
        $serviceRequest = $this->makeServiceRequest($customer);

        $this->actingAs($customer)
            ->post(route('conversations.store', $serviceRequest), ['provider_id' => $anotherCustomer->id])
            ->assertSessionHasErrors('provider_id');

        $this->assertDatabaseCount('conversations', 0);
    }

    public function test_customer_cannot_start_a_chat_on_someone_elses_request(): void
    {
        $owner = $this->makeCustomer();
        $stranger = $this->makeCustomer();
        $provider = $this->makeProvider();
        $serviceRequest = $this->makeServiceRequest($owner);

        $this->actingAs($stranger)
            ->post(route('conversations.store', $serviceRequest), ['provider_id' => $provider->id])
            ->assertForbidden();

        $this->assertDatabaseCount('conversations', 0);
    }

    public function test_nobody_can_start_a_chat_about_a_closed_request(): void
    {
        $provider = $this->makeProvider();

        foreach (['expired', 'cancelled', 'completed'] as $status) {
            $serviceRequest = $this->makeServiceRequest($this->makeCustomer(), $status);

            $this->actingAs($provider)
                ->post(route('conversations.store', $serviceRequest))
                ->assertForbidden();
        }

        $this->assertDatabaseCount('conversations', 0);
    }

    // =====================================================================
    // 2. Opening a chat
    // =====================================================================

    public function test_both_people_can_open_the_chat_and_see_the_messages(): void
    {
        $chat = $this->makeChat();
        $chat->send($chat->customer, 'Hello provider');

        $this->actingAs($chat->customer)->get(route('conversations.show', $chat))
            ->assertOk()->assertSee('Hello provider');

        $this->actingAs($chat->provider)->get(route('conversations.show', $chat))
            ->assertOk()->assertSee('Hello provider');
    }

    public function test_someone_outside_the_chat_cannot_open_send_poll_or_download(): void
    {
        $chat = $this->makeChat();
        $message = $chat->send($chat->customer, 'Private words', 'chat-attachments/file.pdf');
        $outsider = $this->makeProvider();

        $this->actingAs($outsider)->get(route('conversations.show', $chat))->assertForbidden();
        $this->actingAs($outsider)->post(route('messages.store', $chat), ['body' => 'Hi'])->assertForbidden();
        $this->actingAs($outsider)->getJson(route('messages.poll', $chat))->assertForbidden();
        $this->actingAs($outsider)->get(route('messages.attachment', $message))->assertForbidden();

        $this->assertDatabaseCount('messages', 1);
    }

    public function test_opening_the_chat_marks_the_other_persons_messages_as_read(): void
    {
        $chat = $this->makeChat();
        $fromCustomer = $chat->send($chat->customer, 'From the customer');
        $fromProvider = $chat->send($chat->provider, 'From the provider');

        $this->actingAs($chat->provider)->get(route('conversations.show', $chat));

        $this->assertNotNull($fromCustomer->fresh()->read_at);
        $this->assertNull($fromProvider->fresh()->read_at);
    }

    public function test_mark_read_sets_read_at_only_once(): void
    {
        $chat = $this->makeChat();
        $message = $chat->send($chat->customer, 'Hello');

        $message->markRead();
        $firstTime = $message->fresh()->read_at;

        $this->travel(5)->minutes();
        $message->fresh()->markRead();

        $this->assertEquals($firstTime, $message->fresh()->read_at);
    }

    // =====================================================================
    // 3. Sending
    // =====================================================================

    public function test_participant_can_send_a_text_message(): void
    {
        $chat = $this->makeChat();

        $this->actingAs($chat->customer)
            ->post(route('messages.store', $chat), ['body' => 'Hello'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('conversations.show', $chat));

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $chat->id,
            'sender_id' => $chat->customer_id,
            'body' => 'Hello',
        ]);
    }

    public function test_message_of_exactly_2000_characters_is_accepted(): void
    {
        $chat = $this->makeChat();

        $this->actingAs($chat->customer)
            ->post(route('messages.store', $chat), ['body' => str_repeat('a', 2000)])
            ->assertSessionHasNoErrors();
    }

    public function test_message_of_2001_characters_is_rejected(): void
    {
        $chat = $this->makeChat();

        $this->actingAs($chat->customer)
            ->post(route('messages.store', $chat), ['body' => str_repeat('a', 2001)])
            ->assertSessionHasErrors('body');

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_empty_message_without_a_file_is_rejected(): void
    {
        $chat = $this->makeChat();

        $this->actingAs($chat->customer)
            ->post(route('messages.store', $chat), ['body' => ''])
            ->assertSessionHasErrors('body');

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_message_with_only_spaces_is_rejected(): void
    {
        $chat = $this->makeChat();

        $this->actingAs($chat->customer)
            ->post(route('messages.store', $chat), ['body' => '     '])
            ->assertSessionHasErrors('body');
    }

    public function test_message_with_only_an_image_is_accepted_and_stored_privately(): void
    {
        $chat = $this->makeChat();

        $this->actingAs($chat->customer)
            ->post(route('messages.store', $chat), ['attachment' => UploadedFile::fake()->image('photo.jpg')])
            ->assertSessionHasNoErrors();

        $message = Message::first();
        $this->assertNull($message->body);
        Storage::disk('local')->assertExists($message->attachment_path);
    }

    public function test_message_with_a_pdf_and_text_is_accepted(): void
    {
        $chat = $this->makeChat();

        $this->actingAs($chat->customer)
            ->post(route('messages.store', $chat), [
                'body' => 'Here is the quote',
                'attachment' => UploadedFile::fake()->create('quote.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('messages', ['body' => 'Here is the quote']);
    }

    public function test_attachment_of_exactly_2mb_is_accepted(): void
    {
        $chat = $this->makeChat();

        $this->actingAs($chat->customer)
            ->post(route('messages.store', $chat), ['attachment' => UploadedFile::fake()->image('big.jpg')->size(2048)])
            ->assertSessionHasNoErrors();
    }

    public function test_attachment_over_2mb_is_rejected(): void
    {
        $chat = $this->makeChat();

        $this->actingAs($chat->customer)
            ->post(route('messages.store', $chat), ['attachment' => UploadedFile::fake()->image('big.jpg')->size(2049)])
            ->assertSessionHasErrors('attachment');
    }

    public function test_attachment_of_a_wrong_type_is_rejected(): void
    {
        $chat = $this->makeChat();

        $this->actingAs($chat->customer)
            ->post(route('messages.store', $chat), [
                'attachment' => UploadedFile::fake()->create('program.exe', 10, 'application/x-msdownload'),
            ])
            ->assertSessionHasErrors('attachment');
    }

    public function test_nobody_can_send_in_a_closed_chat(): void
    {
        $chat = $this->makeChat('expired');

        $this->actingAs($chat->customer)
            ->post(route('messages.store', $chat), ['body' => 'Anyone there?'])
            ->assertForbidden();

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_sending_a_message_moves_the_chat_to_the_top_of_the_inbox(): void
    {
        $oldChat = $this->makeChat();
        $this->travel(1)->hours();
        $newChat = $this->makeChat();

        // The old chat gets a new message, so it must now come first.
        $this->travel(1)->hours();
        $oldChat->send($oldChat->customer, 'Still there?');

        $first = Conversation::orderByDesc('updated_at')->first();
        $this->assertEquals($oldChat->id, $first->id);
    }

    // =====================================================================
    // 4. Hidden contact details
    // =====================================================================

    public function test_email_address_is_hidden_before_the_booking_is_confirmed(): void
    {
        $chat = $this->makeChat();
        $chat->send($chat->customer, 'Mail me at ali.khan@example.com please');

        $this->actingAs($chat->provider)->get(route('conversations.show', $chat))
            ->assertOk()
            ->assertDontSee('ali.khan@example.com')
            ->assertSee('[contact hidden]');
    }

    public function test_phone_numbers_are_hidden_before_the_booking_is_confirmed(): void
    {
        $chat = $this->makeChat();
        $chat->send($chat->customer, 'Call 01712345678');
        $chat->send($chat->customer, 'Or +880 1712-345679');
        $chat->send($chat->customer, 'Or 01712 345680');

        $this->actingAs($chat->provider)->get(route('conversations.show', $chat))
            ->assertOk()
            ->assertDontSee('01712345678')
            ->assertDontSee('1712-345679')
            ->assertDontSee('345680');
    }

    public function test_dates_and_short_numbers_are_not_hidden(): void
    {
        $chat = $this->makeChat();
        $chat->send($chat->customer, 'Come on 2026-11-28 and I will pay 5000 taka');

        $this->actingAs($chat->provider)->get(route('conversations.show', $chat))
            ->assertOk()
            ->assertSee('2026-11-28')
            ->assertSee('5000 taka')
            ->assertDontSee('[contact hidden]');
    }

    public function test_the_other_persons_phone_and_email_are_hidden_before_the_booking_is_confirmed(): void
    {
        $chat = $this->makeChat('open', [], ['phone' => '01811223344', 'email' => 'provider.secret@example.com']);

        $this->actingAs($chat->customer)->get(route('conversations.show', $chat))
            ->assertOk()
            ->assertDontSee('01811223344')
            ->assertDontSee('provider.secret@example.com');
    }

    public function test_contact_details_and_original_text_are_shown_after_the_booking_is_confirmed(): void
    {
        $chat = $this->makeChat('assigned', [], ['phone' => '01811223344', 'email' => 'provider.secret@example.com']);
        $this->attachBooking($chat, 'confirmed');
        $chat->send($chat->customer, 'Call me on 01712345678');

        $this->actingAs($chat->customer)->get(route('conversations.show', $chat))
            ->assertOk()
            ->assertSee('01811223344')
            ->assertSee('provider.secret@example.com')
            ->assertSee('01712345678')
            ->assertDontSee('[contact hidden]');
    }

    public function test_original_text_is_kept_in_the_database_even_when_hidden_on_screen(): void
    {
        $chat = $this->makeChat();
        $chat->send($chat->customer, 'Call 01712345678');

        $this->assertDatabaseHas('messages', ['body' => 'Call 01712345678']);
    }

    // =====================================================================
    // 5. Booking rules: contacts visible, read-only
    // =====================================================================

    // (Bookings have no "pending" status: F5/F7 create them as Confirmed.
    // A cancelled booking keeps the contacts hidden.)
    public function test_contacts_are_hidden_without_a_booking_and_after_it_is_cancelled(): void
    {
        $chat = $this->makeChat('assigned');
        $this->assertFalse($chat->contactsVisible());

        $this->attachBooking($chat, 'cancelled');
        $this->assertFalse($chat->contactsVisible());
    }

    public function test_the_requests_booking_counts_for_the_chat_with_the_booked_provider_only(): void
    {
        $chat = $this->makeChat('assigned');
        $otherProvider = $this->makeProvider();
        $otherChat = Conversation::create([
            'service_request_id' => $chat->service_request_id,
            'customer_id' => $chat->customer_id,
            'provider_id' => $otherProvider->id,
        ]);

        // A booking made by F5 (accepted quote) or F7 (booked slot), not linked to any chat yet.
        Booking::factory()
            ->for($chat->serviceRequest)
            ->for(ProviderProfile::firstOrCreate(['user_id' => $chat->provider_id]), 'providerProfile')
            ->create();

        $this->assertTrue($chat->fresh()->contactsVisible());
        $this->assertFalse($otherChat->fresh()->contactsVisible());
    }

    public function test_contacts_are_visible_once_the_booking_is_confirmed(): void
    {
        $chat = $this->makeChat('assigned');
        $this->attachBooking($chat, 'confirmed');

        $this->assertTrue($chat->contactsVisible());
        $this->assertFalse($chat->isReadOnly());
    }

    public function test_chat_is_open_for_an_open_request(): void
    {
        $this->assertFalse($this->makeChat('open')->isReadOnly());
    }

    public function test_chat_is_read_only_when_the_request_is_closed(): void
    {
        foreach (['completed', 'expired', 'cancelled'] as $status) {
            $this->assertTrue($this->makeChat($status)->isReadOnly(), 'Status ' . $status . ' should close the chat.');
        }
    }

    public function test_chat_is_read_only_when_the_booking_is_completed_or_cancelled(): void
    {
        foreach (['completed', 'cancelled'] as $status) {
            $chat = $this->makeChat('assigned');
            $this->attachBooking($chat, $status);

            $this->assertTrue($chat->isReadOnly(), 'Booking status ' . $status . ' should close the chat.');
        }
    }

    public function test_closed_chat_page_shows_a_notice_and_no_send_form(): void
    {
        $chat = $this->makeChat('expired');

        $this->actingAs($chat->customer)->get(route('conversations.show', $chat))
            ->assertOk()
            ->assertSee('This conversation is closed')
            ->assertDontSee('Send message');
    }

    // =====================================================================
    // 6. Polling (new messages every 3 seconds)
    // =====================================================================

    public function test_poll_returns_only_newer_messages_and_marks_them_read(): void
    {
        $chat = $this->makeChat();
        $first = $chat->send($chat->customer, 'first message');
        $second = $chat->send($chat->customer, 'second message');

        $response = $this->actingAs($chat->provider)
            ->getJson(route('messages.poll', $chat) . '?after=' . $first->id)
            ->assertOk();

        $this->assertStringContainsString('second message', $response->json('html'));
        $this->assertStringNotContainsString('first message', $response->json('html'));
        $this->assertEquals($second->id, $response->json('last_id'));
        $this->assertNotNull($second->fresh()->read_at);
    }

    public function test_poll_returns_nothing_when_there_are_no_new_messages(): void
    {
        $chat = $this->makeChat();
        $last = $chat->send($chat->customer, 'only message');

        $response = $this->actingAs($chat->provider)
            ->getJson(route('messages.poll', $chat) . '?after=' . $last->id)
            ->assertOk();

        $this->assertSame('', $response->json('html'));
        $this->assertEquals($last->id, $response->json('last_id'));
    }

    public function test_poll_hides_contact_details_too(): void
    {
        $chat = $this->makeChat();
        $chat->send($chat->customer, 'Call 01712345678');

        $response = $this->actingAs($chat->provider)->getJson(route('messages.poll', $chat));

        $this->assertStringNotContainsString('01712345678', $response->json('html'));
    }

    // =====================================================================
    // 7. Inbox
    // =====================================================================

    public function test_inbox_shows_the_other_persons_name_and_the_unread_count(): void
    {
        $chat = $this->makeChat('open', ['name' => 'Nadia Rahman'], ['name' => 'Rahim Uddin']);
        $chat->send($chat->customer, 'One');
        $chat->send($chat->customer, 'Two');

        $this->actingAs($chat->provider)->get(route('conversations.index'))
            ->assertOk()
            ->assertSee('Nadia Rahman')
            ->assertSee('2 new');
    }

    public function test_inbox_does_not_show_other_peoples_chats(): void
    {
        $myChat = $this->makeChat('open', ['name' => 'Nadia Rahman']);
        $this->makeChat('open', ['name' => 'Sabbir Hossain']);

        $this->actingAs($myChat->provider)->get(route('conversations.index'))
            ->assertOk()
            ->assertSee('Nadia Rahman')
            ->assertDontSee('Sabbir Hossain');
    }

    public function test_inbox_is_empty_for_a_new_user(): void
    {
        $this->actingAs($this->makeCustomer())->get(route('conversations.index'))
            ->assertOk()
            ->assertSee('You have no conversations yet');
    }

    public function test_inbox_preview_hides_phone_numbers_too(): void
    {
        $chat = $this->makeChat();
        $chat->send($chat->customer, 'Call 01712345678');

        $this->actingAs($chat->provider)->get(route('conversations.index'))
            ->assertOk()
            ->assertDontSee('01712345678');
    }

    // =====================================================================
    // 8. Attachments
    // =====================================================================

    public function test_participants_can_open_an_attachment_and_an_outsider_cannot(): void
    {
        $chat = $this->makeChat();

        $this->actingAs($chat->customer)->post(route('messages.store', $chat), [
            'attachment' => UploadedFile::fake()->image('photo.jpg'),
        ]);
        $message = Message::first();

        $this->actingAs($chat->customer)->get(route('messages.attachment', $message))->assertOk();
        $this->actingAs($chat->provider)->get(route('messages.attachment', $message))->assertOk();
        $this->actingAs($this->makeProvider())->get(route('messages.attachment', $message))->assertForbidden();
    }

    public function test_message_without_an_attachment_gives_404_on_the_attachment_route(): void
    {
        $chat = $this->makeChat();
        $message = $chat->send($chat->customer, 'Text only');

        $this->actingAs($chat->provider)->get(route('messages.attachment', $message))->assertNotFound();
    }

    // =====================================================================
    // 9. Who is the other person?
    // =====================================================================

    public function test_other_party_is_the_person_who_is_not_me(): void
    {
        $chat = $this->makeChat();

        $this->assertEquals($chat->provider_id, $chat->otherParty($chat->customer)->id);
        $this->assertEquals($chat->customer_id, $chat->otherParty($chat->provider)->id);
    }
}
