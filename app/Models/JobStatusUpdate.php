<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * F15: one step on a job's timeline (On the way, Arrived, In progress, Completed),
 * with the time it happened and an optional note from the provider.
 */
class JobStatusUpdate extends Model
{
    protected $fillable = ['status', 'note', 'occurred_at'];

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
