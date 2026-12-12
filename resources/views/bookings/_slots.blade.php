{{--
    F7: the free start times on the chosen day, as radio buttons named "slot".
    Needs: $slots (H:i strings), $selected (H:i or null).
--}}
<fieldset>
    <legend class="label">Time</legend>
    <div class="grid grid-cols-3 gap-2 sm:grid-cols-5">
        @foreach ($slots as $slot)
            <label class="cursor-pointer">
                <input type="radio" name="slot" value="{{ $slot }}" class="peer sr-only" @checked(old('slot', $selected) === $slot) required>
                <span class="block rounded-lg border border-stone-300 bg-white px-2 py-2 text-center text-sm font-medium text-stone-800 peer-checked:border-teal-700 peer-checked:bg-teal-700 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-teal-600 hover:border-teal-500">
                    {{ \Carbon\Carbon::createFromFormat('H:i', $slot)->format('g:i a') }}
                </span>
            </label>
        @endforeach
    </div>
    @error('slot')
        <p class="field-error">{{ $message }}</p>
    @enderror
    @error('date')
        <p class="field-error">{{ $message }}</p>
    @enderror
</fieldset>
