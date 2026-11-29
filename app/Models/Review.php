<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Review extends Model { protected $fillable=['booking_id','customer_id','provider_profile_id','quality_score','punctuality_score','value_score','comment','provider_reply','replied_at','moderation_status']; protected function casts(): array { return ['replied_at'=>'datetime']; } public function booking(): BelongsTo { return $this->belongsTo(Booking::class); } public function customer(): BelongsTo { return $this->belongsTo(User::class, 'customer_id'); } public function providerProfile(): BelongsTo { return $this->belongsTo(ProviderProfile::class); } public function overallScore(): float { return round(($this->quality_score + $this->punctuality_score + $this->value_score) / 3, 2); } }
