<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApplyPromoCodeRequest;
use App\Models\Booking;
use App\Models\PromoCode;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;

/**
 * F9: the customer applies a promo code at checkout, before paying (F8).
 */
class PromoRedemptionController extends Controller
{
    public function store(ApplyPromoCodeRequest $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->customer_id === $request->user()->id, 403);

        $promo = PromoCode::findByCode($request->validated('code'));

        if ($promo === null) {
            return back()->withErrors(['code' => 'There is no promo code '.PromoCode::normalise($request->validated('code')).'.'])->withInput();
        }

        try {
            $redemption = $promo->redeem($booking);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['code' => $exception->getMessage()])->withInput();
        }

        $booking->refresh();
        $next = $booking->payable() > 0
            ? 'You now pay '.$booking->payableLabel().'.'
            : 'There is nothing left to pay, so this booking is marked as paid.';

        return redirect()->route('bookings.show', $booking)
            ->with('status', 'Promo code '.$promo->code.' applied: '.\App\Support\Money::bdt($redemption->discount_amount).' off. '.$next);
    }
}
