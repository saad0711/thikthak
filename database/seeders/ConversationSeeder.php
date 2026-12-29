<?php

namespace Database\Seeders;

use App\Models\Conversation;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Database\Seeder;

// Makes one demo chat so you can try F12 right away.
// It uses the FIRST service request in your database (made with F4) and a provider.
// Run it with:  php artisan db:seed --class=ConversationSeeder
class ConversationSeeder extends Seeder
{
    public function run(): void
    {
        $serviceRequest = ServiceRequest::first();
        $provider = User::where('email', 'provider@thikthak.test')->first()
            ?? User::where('role', 'provider')->first();

        if ($serviceRequest === null || $provider === null) {
            $this->command?->warn('Skipped: you need at least one service request (F4) and one provider account.');
            return;
        }

        $customer = User::find($serviceRequest->customer_id);

        if ($customer === null) {
            $this->command?->warn('Skipped: the first service request has no customer.');
            return;
        }

        $conversation = Conversation::firstOrCreate(
            ['service_request_id' => $serviceRequest->id, 'provider_id' => $provider->id],
            ['customer_id' => $customer->id]
        );

        // Only add the demo messages once.
        if ($conversation->messages()->count() === 0) {
            $conversation->send($customer, 'Hello, can you do this job this week?');
            $conversation->send($provider, 'Yes, I can. What time suits you?');
            // The phone number below is hidden on screen until a booking is confirmed.
            $conversation->send($customer, 'Mornings are best. Call me on 01712345678.');
        }

        $this->command?->info('Demo chat ready between ' . $customer->name . ' (customer) and ' . $provider->name . ' (provider).');
    }
}
