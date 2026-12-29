<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PromoCodeRequest;
use App\Models\PromoCode;
use App\Models\ServiceCategory;
use Illuminate\Database\Eloquent\Builder;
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
            'categories' => $this->categoryOptions(),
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
            'categories' => $this->categoryOptions($promoCode),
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

    /**
     * The categories to choose from: the active ones, plus the code's own
     * category even if it is switched off, so saving the form keeps it.
     *
     * @return array<int, string>
     */
    private function categoryOptions(?PromoCode $promoCode = null): array
    {
        return ServiceCategory::query()
            ->where(fn (Builder $query) => $query->active()
                ->when($promoCode?->service_category_id, fn (Builder $q, int $id) => $q->orWhere('id', $id)))
            ->ordered()
            ->get()
            ->mapWithKeys(fn (ServiceCategory $category) => [
                $category->id => $category->name.($category->is_active ? '' : ' (switched off)'),
            ])
            ->all();
    }
}
