<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class JobStatusUpdate extends Model { protected $fillable = ['status', 'note', 'occurred_at']; protected function casts(): array { return ['occurred_at' => 'datetime']; } public function booking(): BelongsTo { return $this->belongsTo(Booking::class); } }
