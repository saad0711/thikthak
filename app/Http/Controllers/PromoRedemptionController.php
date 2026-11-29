<?php
namespace App\Http\Controllers;
use App\Http\Requests\ApplyPromoCodeRequest;
use App\Models\Booking;
use App\Models\PromoCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
class PromoRedemptionController extends Controller { public function store(ApplyPromoCodeRequest $request, Booking $booking): RedirectResponse { abort_unless($booking->customer_id === $request->user()->id, 403); try { DB::transaction(function () use ($request, $booking) { $locked = Booking::whereKey($booking)->lockForUpdate()->firstOrFail(); abort_if($locked->discount > 0 || $locked->status === 'cancelled', 422, 'A promo code cannot be applied to this booking.'); $promo = PromoCode::where('code', strtoupper(trim($request->validated('code'))))->lockForUpdate()->first(); abort_unless($promo, 422, 'Promo code not found.'); abort_if($reason = $promo->rejectionReason($locked), 422, $reason); $discount = $promo->discountFor($locked); $locked->update(['discount'=>$discount]); $promo->redemptions()->create(['booking_id'=>$locked->id,'user_id'=>$locked->customer_id,'discount_amount'=>$discount]); }); } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) { return back()->withErrors(['code'=>$exception->getMessage()]); } return back()->with('success','Promo code applied.'); } }
