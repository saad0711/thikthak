<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PromoCodeRequest;
use App\Models\PromoCode;
use App\Models\ServiceCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * F9: the admin manages promo codes. Codes are switched off rather than
 * deleted, so past bookings keep a record of the code they used.
 */
class PromoCodeController extends Controller
{
    public function index(): View
    {
        return view('admin.promos.index', [
            'promos' => PromoCode::query()->with('category')->withCount('redemptions')->latest()->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('admin.promos.form', [
            'promoCode' => new PromoCode(['is_active' => true, 'min_order_amount' => 0]),
            'categories' => ServiceCategory::active()->ordered()->get(),
        ]);
    }

    public function store(PromoCodeRequest $request): RedirectResponse
    {
        PromoCode::create($request->validated());

        return redirect()->route('admin.promos.index')->with('status', 'Promo code created.');
    }

    public function edit(PromoCode $promoCode): View
    {
        return view('admin.promos.form', [
            'promoCode' => $promoCode,
            'categories' => ServiceCategory::active()->ordered()->get(),
        ]);
    }

    public function update(PromoCodeRequest $request, PromoCode $promoCode): RedirectResponse
    {
        $promoCode->update($request->validated());

        return redirect()->route('admin.promos.index')->with('status', 'Promo code updated.');
    }

    public function toggle(PromoCode $promoCode): RedirectResponse
    {
        $promoCode->update(['is_active' => ! $promoCode->is_active]);

        return back()->with('status', $promoCode->code.' is now '.($promoCode->is_active ? 'active' : 'switched off').'.');
    }
}
