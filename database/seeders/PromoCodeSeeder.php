<?php

namespace Database\Seeders;

use App\Models\PromoCode;
use App\Models\ServiceCategory;
use Illuminate\Database\Seeder;

/**
 * F9 demo promo codes: one of each kind, so every rule can be shown in a demo.
 */
class PromoCodeSeeder extends Seeder
{
    public function run(): void
    {
        $codes = [
            // 20% off, at most ৳300, once per customer.
            ['code' => 'WELCOME20', 'discount_type' => PromoCode::PERCENTAGE, 'discount_value' => 20, 'max_discount' => 300, 'per_user_usage_limit' => 1],
            // ৳150 off bookings of ৳1,000 or more, first 50 uses.
            ['code' => 'SAVE150', 'discount_type' => PromoCode::FIXED, 'discount_value' => 150, 'min_order_amount' => 1000, 'total_usage_limit' => 50],
            // Only for the first category (shows the category rule).
            ['code' => 'CATEGORY10', 'discount_type' => PromoCode::PERCENTAGE, 'discount_value' => 10, 'service_category_id' => ServiceCategory::query()->orderBy('id')->value('id')],
            // Already expired (shows the expiry message).
            ['code' => 'OLDDEAL', 'discount_type' => PromoCode::PERCENTAGE, 'discount_value' => 30, 'starts_at' => now()->subMonths(2), 'expires_at' => now()->subMonth()],
        ];

        foreach ($codes as $code) {
            PromoCode::updateOrCreate(['code' => $code['code']], [
                'min_order_amount' => 0,
                'starts_at' => now()->subDay(),
                'expires_at' => now()->addMonths(3),
                'is_active' => true,
                ...$code,
            ]);
        }
    }
}
