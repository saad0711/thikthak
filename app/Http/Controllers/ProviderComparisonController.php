<?php
namespace App\Http\Controllers;
use App\Models\ProviderProfile;
use App\Services\SlotGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
class ProviderComparisonController extends Controller
{
    public function show(Request $request, SlotGenerator $slots): View
    {
        $ids = array_values(array_unique(array_filter(explode(',', (string) $request->query('providers')))));
        abort_unless(count($ids) >= 2 && count($ids) <= 4, 422, 'Select between two and four providers.');
        $providers = ProviderProfile::with(['user', 'services', 'reviews', 'workingHours', 'daysOff', 'serviceRequestResponses' => fn ($query) => $query->whereNotNull('first_responded_at')])->whereIn('id', $ids)->get();
        abort_unless($providers->count() === count($ids), 404);

        $nextSlots = [];
        foreach ($providers as $provider) {
            $nextSlots[$provider->id] = $this->nextSlot($provider, $slots);
        }

        return view('providers.compare', compact('providers', 'nextSlots'));
    }

    private function nextSlot(ProviderProfile $provider, SlotGenerator $slots): ?string
    {
        for ($offset = 0; $offset < 14; $offset++) {
            $date = CarbonImmutable::today()->addDays($offset);
            $available = $slots->generate($provider, $date);
            if ($available !== []) return $date->format('d M').' '.$available[0];
        }
        return null;
    }
}
