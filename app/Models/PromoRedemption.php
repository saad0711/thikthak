<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PromoRedemption extends Model { protected $fillable=['promo_code_id','booking_id','user_id','discount_amount']; }
