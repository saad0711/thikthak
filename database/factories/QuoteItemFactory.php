<?php

namespace Database\Factories;

use App\Enums\QuoteItemType;
use App\Models\Quotation;
use App\Models\QuoteItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuoteItem>
 */
class QuoteItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'quotation_id' => Quotation::factory(),
            'type' => QuoteItemType::Labour,
            'description' => fake()->words(3, true),
            'quantity' => 1,
            'unit_price' => 500,
        ];
    }
}
