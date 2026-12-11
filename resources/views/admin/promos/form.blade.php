@extends('layouts.app')

@section('title', $promoCode->exists ? 'Edit promo code' : 'Create a promo code')

{{-- F9: create or edit a promo code and its limits. --}}
@section('content')
    <div class="mx-auto max-w-3xl">
        <nav class="text-sm text-stone-500">
            <a href="{{ route('admin.promos.index') }}" class="hover:text-stone-800">Promo codes</a> /
            <span class="text-stone-800">{{ $promoCode->exists ? $promoCode->code : 'New' }}</span>
        </nav>

        <h1 class="page-title mt-3">{{ $promoCode->exists ? 'Edit '.$promoCode->code : 'Create a promo code' }}</h1>

        <form method="POST" action="{{ $promoCode->exists ? route('admin.promos.update', $promoCode) : route('admin.promos.store') }}" class="card mt-6 space-y-5">
            @csrf
            @if ($promoCode->exists)
                @method('PUT')
            @endif

            <x-input label="Code" name="code" :value="$promoCode->code" maxlength="40" hint="Capital letters, numbers, dashes and underscores, e.g. EID20." required />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-select label="Discount type" name="discount_type" :value="$promoCode->discount_type"
                          :options="[\App\Models\PromoCode::PERCENTAGE => 'Percentage of the price', \App\Models\PromoCode::FIXED => 'Fixed amount (BDT)']" required />
                <x-input label="Discount value" name="discount_value" type="number" step="0.01" min="0.01" :value="$promoCode->discount_value" required />
                <x-input label="Minimum booking price (BDT)" name="min_order_amount" type="number" step="0.01" min="0" :value="$promoCode->min_order_amount ?? 0" required />
                <x-input label="Maximum discount (BDT, optional)" name="max_discount" type="number" step="0.01" min="0.01" :value="$promoCode->max_discount" />
                <x-input label="Starts" name="starts_at" type="datetime-local" :value="$promoCode->starts_at?->format('Y-m-d\TH:i')" required />
                <x-input label="Expires" name="expires_at" type="datetime-local" :value="$promoCode->expires_at?->format('Y-m-d\TH:i')" required />
                <x-select label="Service category (optional)" name="service_category_id" :value="$promoCode->service_category_id"
                          :options="$categories->pluck('name', 'id')->all()" placeholder="Any category" />
                <div></div>
                <x-input label="Total uses (optional)" name="total_usage_limit" type="number" min="1" :value="$promoCode->total_usage_limit" hint="Leave empty for no limit." />
                <x-input label="Uses per customer (optional)" name="per_user_usage_limit" type="number" min="1" :value="$promoCode->per_user_usage_limit" hint="Leave empty for no limit." />
            </div>

            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" class="rounded border-stone-300" @checked(old('is_active', $promoCode->is_active ?? true))>
                Active
            </label>

            <div class="flex gap-3">
                <button type="submit" class="btn-primary">Save promo code</button>
                <a href="{{ route('admin.promos.index') }}" class="btn-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
