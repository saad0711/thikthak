<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ServiceRequestMode;
use App\Enums\ServiceRequestStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\ServiceRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * F20 demo data: three more customers and about a month of past bookings and
 * payments across the demo providers, so the analytics dashboard has
 * something to show. The same "random" data every run (fixed seed).
 * Run after DemoProvidersSeeder. Every account uses the password "password".
 */
class AnalyticsDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('email', 'customer2@thikthak.test')->exists()) {
            return;
        }

        $customers = collect([
            ['Farzana Akter', 'customer2@thikthak.test', '01700000010', 'Gulshan'],
            ['Tanvir Hasan', 'customer3@thikthak.test', '01700000011', 'Mirpur'],
            ['Mehedi Islam', 'customer4@thikthak.test', '01700000012', 'Uttara'],
        ])->map(function (array $row) {
            [$name, $email, $phone, $area] = $row;
            $user = new User(['name' => $name, 'email' => $email, 'phone' => $phone, 'area' => $area, 'password' => 'password']);
            $user->role = UserRole::Customer;
            $user->is_active = true;
            $user->email_verified_at = now();
            $user->save();

            return $user;
        })->push(User::where('email', 'customer@thikthak.test')->firstOrFail());

        $providers = ProviderProfile::query()->with(['user', 'services'])->whereHas('services')->get();
        if ($providers->isEmpty()) {
            return;
        }

        mt_srand(2026);
        $rate = (float) config('thikthak.payments.commission_percent');

        foreach (range(29, 1) as $daysAgo) {
            // Up to three bookings a day.
            for ($left = mt_rand(0, 3); $left > 0; $left--) {
                $provider = $providers[mt_rand(0, $providers->count() - 1)];
                $service = $provider->services[mt_rand(0, $provider->services->count() - 1)];
                $customer = $customers[mt_rand(0, $customers->count() - 1)];
                $price = (float) $service->pivot->price;
                $start = CarbonImmutable::today()->subDays($daysAgo)->setTime(mt_rand(9, 16), 0);
                $roll = mt_rand(1, 100);
                $status = $roll <= 78 ? BookingStatus::Completed : ($roll <= 93 ? BookingStatus::Cancelled : BookingStatus::Confirmed);

                $request = new ServiceRequest([
                    'service_id' => $service->id,
                    'title' => $service->name.' with '.$provider->user->name,
                    'description' => 'Demo job for the analytics dashboard.',
                    'budget_min' => $price,
                    'budget_max' => $price,
                    'deadline' => $start->toDateString(),
                    'area_name' => $customer->area,
                ]);
                $request->customer()->associate($customer);
                $request->request_mode = ServiceRequestMode::Direct;
                $request->status = match ($status) {
                    BookingStatus::Completed => ServiceRequestStatus::Completed,
                    BookingStatus::Cancelled => ServiceRequestStatus::Cancelled,
                    default => ServiceRequestStatus::Assigned,
                };
                $request->created_at = $start->subDay();
                $request->save();

                $booking = new Booking([
                    'scheduled_start' => $start,
                    'scheduled_end' => $start->addMinutes($provider->slot_minutes),
                    'agreed_price' => $price,
                ]);
                $booking->serviceRequest()->associate($request);
                $booking->customer()->associate($customer);
                $booking->providerProfile()->associate($provider);
                $booking->status = $status;
                if ($status === BookingStatus::Completed) {
                    $booking->completed_at = $start->addHour();
                    $booking->customer_confirmed_at = $start->addMinutes(90);
                }
                if ($status === BookingStatus::Cancelled) {
                    $booking->cancelled_at = $start->subHours(mt_rand(2, 40));
                    $booking->cancelled_by = mt_rand(0, 2) === 0 ? UserRole::Provider : UserRole::Customer;
                    $booking->is_late_cancellation = $start->diffInHours($booking->cancelled_at, true) < 24;
                }
                $booking->created_at = $start->subDay();
                $booking->save();

                if ($status === BookingStatus::Completed) {
                    $payment = new Payment;
                    $payment->booking()->associate($booking);
                    $payment->customer_id = $customer->id;
                    $payment->provider_profile_id = $provider->id;
                    $payment->method = mt_rand(1, 10) <= 7 ? PaymentMethod::Online : PaymentMethod::Cash;
                    $payment->gateway = $payment->method === PaymentMethod::Online ? 'test' : null;
                    $payment->status = PaymentStatus::Paid;
                    $payment->amount = $price;
                    $payment->commission_rate = $rate;
                    $payment->commission = round($price * $rate / 100, 2);
                    $payment->transaction_reference = 'TTDEMO'.$start->format('ymd').str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT);
                    $payment->settled_at = $start->addHours(2);
                    $payment->save();
                    // The PDF receipt is written the first time someone opens it.
                    $payment->forceFill(['receipt_number' => 'RCPT-'.$start->format('Y').'-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT)])->save();
                }
            }
        }
    }
}
