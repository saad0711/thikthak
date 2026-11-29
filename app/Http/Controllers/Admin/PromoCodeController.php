<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Http\Requests\PromoCodeRequest;
use App\Models\PromoCode;
use App\Models\ServiceCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
class PromoCodeController extends Controller { public function index(): View { return view('admin.promos.index',['promos'=>PromoCode::latest()->paginate(20)]); } public function create(): View { return view('admin.promos.form',['promoCode'=>new PromoCode(),'categories'=>ServiceCategory::active()->ordered()->get()]); } public function store(PromoCodeRequest $request): RedirectResponse { PromoCode::create($request->validated()); return redirect()->route('admin.promos.index')->with('success','Promo code created.'); } public function edit(PromoCode $promoCode): View { return view('admin.promos.form',['promoCode'=>$promoCode,'categories'=>ServiceCategory::active()->ordered()->get()]); } public function update(PromoCodeRequest $request, PromoCode $promoCode): RedirectResponse { $promoCode->update($request->validated()); return redirect()->route('admin.promos.index')->with('success','Promo code updated.'); } }
