<?php

namespace App\Models;

use App\Enums\QuoteItemType;
use App\Support\Money;
use Database\Factories\QuoteItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * F5: itemized line in a provider's quotation (labour, materials or other).
 */
class QuoteItem extends Model
{
    /** @use HasFactory<QuoteItemFactory> */
    use HasFactory;

    protected $fillable = [
        'quotation_id',
        'type',
        'description',
        'quantity',
        'unit_price',
    ];

    protected function casts(): array
    {
        return [
            'type' => QuoteItemType::class,
            'quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /**
     * Derived attribute `/ subtotal` from the class diagram.
     */
    public function subtotal(): float
    {
        return round((float) $this->quantity * (float) $this->unit_price, 2);
    }

    public function subtotalLabel(): string
    {
        return Money::bdt($this->subtotal());
    }
}
