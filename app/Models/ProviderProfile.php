<?php

namespace App\Models;

use App\Models\Concerns\HasAvailability;
use App\Models\Concerns\HasBookings;
use App\Models\Concerns\HasDiscovery;
use App\Models\Concerns\HasF13ProviderProfile;
use App\Models\Concerns\HasF16Earnings;
use App\Models\Concerns\HasInstantJobs;
use App\Models\Concerns\HasMatchingMetrics;
use App\Models\Concerns\HasQuotations;
use App\Models\Concerns\HasReputation;
use App\Models\Concerns\HasVerification;
use Database\Factories\ProviderProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Shared provider-only record. Each feature adds its behaviour through its own trait:
 * F13 HasF13ProviderProfile (profile, portfolio), F14 HasAvailability (working hours),
 * F17 HasVerification (NID verification, verified check),
 * F5 HasQuotations (quotations, bookings relation),
 * F2 HasDiscovery (distance, who can be found), F7 HasBookings (free slots,

 * reliability), F6/F8 HasInstantJobs (instant-job offers, payments received)
 * and F3/F10 HasReputation (reviews, average rating, jobs done, response time).

 * reliability), F6/F8 HasInstantJobs (instant-job offers, payments received),
 * F3 HasReputation (jobs done, response time) and F18 HasMatchingMetrics
 * (acceptance rate, current workload).
 */
class ProviderProfile extends Model
{
    /** @use HasFactory<ProviderProfileFactory> */
    use HasAvailability, HasBookings, HasDiscovery, HasF13ProviderProfile, HasF16Earnings, HasFactory, HasInstantJobs, HasMatchingMetrics, HasQuotations, HasReputation, HasVerification;

    public const MAX_PORTFOLIO_ITEMS = 12;

    public const MIN_COMPLETENESS_TO_GO_ONLINE = 60;

    protected $fillable = [
        'user_id',
        'bio',
        'photo_path',
        'years_experience',
        'area_name',
        'latitude',
        'longitude',
        'radius_km',
        'is_online',
        'slot_minutes',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'is_online' => 'boolean',
            'slot_minutes' => 'integer',
            'years_experience' => 'integer',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'radius_km' => 'integer',
            'verified_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
