{{--
    F7: the next days with how many free slots each has.
    Needs: $days (date + free count), $date (the chosen day or null), $dayUrl (a function: date string → URL).
--}}
<div class="flex gap-2 overflow-x-auto pb-1">
    @foreach ($days as $day)
        @php($chosen = $date && $date->isSameDay($day['date']))
        @if ($day['free'] > 0)
            <a href="{{ $dayUrl($day['date']->toDateString()) }}"
               @class([
                   'flex w-20 shrink-0 flex-col items-center rounded-lg border px-2 py-2 text-center',
                   'border-teal-700 bg-teal-700 text-white' => $chosen,
                   'border-stone-300 bg-white text-stone-800 hover:border-teal-500' => ! $chosen,
               ])>
                <span class="text-xs uppercase">{{ $day['date']->isToday() ? 'Today' : $day['date']->format('D') }}</span>
                <span class="text-sm font-semibold">{{ $day['date']->format('j M') }}</span>
                <span @class(['text-xs', 'text-teal-100' => $chosen, 'text-teal-700' => ! $chosen])>{{ $day['free'] }} free</span>
            </a>
        @else
            <span class="flex w-20 shrink-0 flex-col items-center rounded-lg border border-dashed border-stone-200 px-2 py-2 text-center text-stone-400">
                <span class="text-xs uppercase">{{ $day['date']->isToday() ? 'Today' : $day['date']->format('D') }}</span>
                <span class="text-sm font-semibold">{{ $day['date']->format('j M') }}</span>
                <span class="text-xs">No slots</span>
            </span>
        @endif
    @endforeach
</div>
