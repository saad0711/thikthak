@php
    $existingItems = old('items');
    if ($existingItems === null && isset($quotation)) {
        $existingItems = $quotation->items->map(fn ($item) => [
            'type' => $item->type->value,
            'description' => $item->description,
            'quantity' => (float) $item->quantity,
            'unit_price' => (float) $item->unit_price,
        ])->all();
    }
    if (empty($existingItems)) {
        $existingItems = [
            ['type' => 'labour', 'description' => 'Service labour charge', 'quantity' => 1, 'unit_price' => ''],
        ];
    }
@endphp

<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <section class="card">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-stone-900">Itemized Breakdown</h2>
                    <p class="hint">List labour, materials, and any other charges separately.</p>
                </div>
                <button type="button" id="add-quote-item" class="btn-secondary text-xs">+ Add line item</button>
            </div>

            @error('items')
                <p class="field-error mt-2">{{ $message }}</p>
            @enderror

            <div id="quote-items-container" class="mt-4 space-y-3">
                @foreach ($existingItems as $idx => $item)
                    <div class="quote-item-row rounded-lg border border-stone-200 bg-stone-50/60 p-3">
                        <div class="grid gap-3 sm:grid-cols-12">
                            <div class="sm:col-span-3">
                                <label class="label text-xs">Type</label>
                                <select name="items[{{ $idx }}][type]" class="input text-xs" required>
                                    @foreach ($itemTypes as $type)
                                        <option value="{{ $type->value }}" @selected(($item['type'] ?? 'labour') === $type->value)>
                                            {{ $type->label() }}
                                        </option>
                                    @endforeach
                                </select>
                                @error("items.{$idx}.type")
                                    <p class="field-error text-xs">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sm:col-span-4">
                                <label class="label text-xs">Description</label>
                                <input type="text" name="items[{{ $idx }}][description]" value="{{ $item['description'] ?? '' }}"
                                       placeholder="e.g. Copper pipe replacement" maxlength="255" class="input text-xs" required>
                                @error("items.{$idx}.description")
                                    <p class="field-error text-xs">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sm:col-span-2">
                                <label class="label text-xs">Qty</label>
                                <input type="number" step="0.1" min="0.1" max="1000"
                                       name="items[{{ $idx }}][quantity]" value="{{ $item['quantity'] ?? 1 }}"
                                       class="input quote-qty text-xs" required>
                                @error("items.{$idx}.quantity")
                                    <p class="field-error text-xs">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sm:col-span-2">
                                <label class="label text-xs">Unit (BDT)</label>
                                <input type="number" step="1" min="0" max="1000000"
                                       name="items[{{ $idx }}][unit_price]" value="{{ $item['unit_price'] ?? '' }}"
                                       class="input quote-price text-xs" required>
                                @error("items.{$idx}.unit_price")
                                    <p class="field-error text-xs">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="flex items-end justify-between sm:col-span-1 sm:justify-end">
                                <button type="button" class="remove-quote-item text-xs font-medium text-rose-600 hover:text-rose-800 py-2 cursor-pointer"
                                        title="Remove item">
                                    Remove
                                </button>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-4 flex items-center justify-between border-t border-stone-200 pt-4">
                <span class="text-sm font-medium text-stone-700">Estimated Total</span>
                <span id="quote-grand-total" class="text-xl font-bold text-teal-700">৳0</span>
            </div>
        </section>

        <section class="card space-y-4">
            <h2 class="text-base font-semibold text-stone-900">Schedule &amp; Terms</h2>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="duration_hours" class="label">Estimated duration (hours)</label>
                    <input id="duration_hours" type="number" step="0.5" min="0.5" max="240" name="duration_hours"
                           value="{{ old('duration_hours', isset($quotation) ? (float) $quotation->duration_hours : '2') }}"
                           class="input" required>
                    @error('duration_hours')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="valid_until" class="label">Valid until</label>
                    <input id="valid_until" type="date" name="valid_until"
                           min="{{ today()->toDateString() }}"
                           max="{{ today()->addDays(90)->toDateString() }}"
                           value="{{ old('valid_until', isset($quotation) ? $quotation->valid_until->toDateString() : today()->addDays(7)->toDateString()) }}"
                           class="input" required>
                    @error('valid_until')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="notes" class="label">Notes for the customer (optional)</label>
                <textarea id="notes" name="notes" rows="3" maxlength="1000" class="input"
                          placeholder="Mention warranty, spare part brand, or site visit notes...">{{ old('notes', $quotation->notes ?? '') }}</textarea>
                @error('notes')
                    <p class="field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <a href="{{ route('provider.jobs.show', $serviceRequest) }}" class="btn-secondary">Cancel</a>
                <button type="submit" class="btn-primary">{{ $submitLabel }}</button>
            </div>
        </section>
    </div>

    <aside class="space-y-6">
        <section class="card">
            <h2 class="font-semibold text-stone-900">Job Summary</h2>
            <p class="mt-1 text-sm font-medium text-teal-700">{{ $serviceRequest->title }}</p>
            <p class="mt-1 text-xs text-stone-500">{{ $serviceRequest->service->category->name }} &middot; {{ $serviceRequest->service->name }}</p>
            <dl class="mt-4 space-y-2.5 text-sm">
                <div>
                    <dt class="text-stone-500">Customer budget</dt>
                    <dd class="font-medium">{{ $serviceRequest->budgetLabel() }}</dd>
                </div>
                <div>
                    <dt class="text-stone-500">Needed by</dt>
                    <dd class="font-medium">{{ $serviceRequest->deadline->format('j M Y') }}</dd>
                </div>
                <div>
                    <dt class="text-stone-500">Area</dt>
                    <dd class="font-medium">{{ $serviceRequest->area_name }}</dd>
                </div>
            </dl>
        </section>
    </aside>
</div>

<template id="quote-item-template">
    <div class="quote-item-row rounded-lg border border-stone-200 bg-stone-50/60 p-3">
        <div class="grid gap-3 sm:grid-cols-12">
            <div class="sm:col-span-3">
                <label class="label text-xs">Type</label>
                <select name="items[__IDX__][type]" class="input text-xs" required>
                    @foreach ($itemTypes as $type)
                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-4">
                <label class="label text-xs">Description</label>
                <input type="text" name="items[__IDX__][description]" placeholder="Item description" maxlength="255" class="input text-xs" required>
            </div>
            <div class="sm:col-span-2">
                <label class="label text-xs">Qty</label>
                <input type="number" step="0.1" min="0.1" max="1000" name="items[__IDX__][quantity]" value="1" class="input quote-qty text-xs" required>
            </div>
            <div class="sm:col-span-2">
                <label class="label text-xs">Unit (BDT)</label>
                <input type="number" step="1" min="0" max="1000000" name="items[__IDX__][unit_price]" value="0" class="input quote-price text-xs" required>
            </div>
            <div class="flex items-end justify-between sm:col-span-1 sm:justify-end">
                <button type="button" class="remove-quote-item text-xs font-medium text-rose-600 hover:text-rose-800 py-2 cursor-pointer">
                    Remove
                </button>
            </div>
        </div>
    </div>
</template>

<script>
    (function () {
        const container = document.getElementById('quote-items-container');
        const template = document.getElementById('quote-item-template');
        const addBtn = document.getElementById('add-quote-item');
        const totalEl = document.getElementById('quote-grand-total');
        let nextIdx = {{ count($existingItems) }};

        function recalcTotal() {
            let total = 0;
            container.querySelectorAll('.quote-item-row').forEach((row) => {
                const qty = parseFloat(row.querySelector('.quote-qty')?.value || 0);
                const price = parseFloat(row.querySelector('.quote-price')?.value || 0);
                if (!isNaN(qty) && !isNaN(price)) {
                    total += qty * price;
                }
            });
            totalEl.textContent = '৳' + Math.round(total).toLocaleString();
        }

        addBtn?.addEventListener('click', () => {
            const html = template.innerHTML.replaceAll('__IDX__', nextIdx++);
            container.insertAdjacentHTML('beforeend', html);
            recalcTotal();
        });

        container?.addEventListener('click', (e) => {
            if (e.target.classList.contains('remove-quote-item')) {
                const rows = container.querySelectorAll('.quote-item-row');
                if (rows.length > 1) {
                    e.target.closest('.quote-item-row').remove();
                    recalcTotal();
                }
            }
        });

        container?.addEventListener('input', recalcTotal);
        recalcTotal();
    })();
</script>
