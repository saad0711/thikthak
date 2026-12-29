<?php

namespace Tests\Feature\Discovery;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Support\GeoDistance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

/**
 * F2 Location-Based Provider Discovery.
 * Dhanmondi's centre in config/thikthak.php is 23.7461, 90.3742.
 */
class ProviderDiscoveryTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    public function test_providers_covering_the_area_are_listed_nearest_first(): void
    {
        $this->makeProvider('Far Wide Uttara', 23.8740, 90.3990, 20);   // ~14 km, but travels 20 km
        $this->makeProvider('Near Dhanmondi', 23.7465, 90.3760, 6);     // ~0.2 km
        $this->makeProvider('Mid Mirpur', 23.8069, 90.3687, 10);        // ~6.8 km

        $this->get(route('providers.index', ['area' => 'Dhanmondi']))
            ->assertOk()
            ->assertSeeInOrder(['Near Dhanmondi', 'Mid Mirpur', 'Far Wide Uttara'])
            ->assertSee('3 providers');
    }

    public function test_providers_whose_radius_does_not_reach_the_location_are_hidden(): void
    {
        $this->makeProvider('Uttara Short Range', 23.8740, 90.3990, 7);  // ~14 km away, travels only 7 km
        $this->makeProvider('Near Dhanmondi', 23.7465, 90.3760, 6);

        $this->get(route('providers.index', ['area' => 'Dhanmondi']))
            ->assertSee('Near Dhanmondi')
            ->assertDontSee('Uttara Short Range');
    }

    public function test_inactive_providers_and_providers_without_a_service_area_are_hidden(): void
    {
        $this->makeProvider('Suspended Provider', 23.7465, 90.3760, 6, active: false);
        User::factory()->provider()->create(['name' => 'No Pin Provider']);

        $this->get(route('providers.index', ['area' => 'Dhanmondi']))
            ->assertSee('No providers cover Dhanmondi')
            ->assertDontSee('Suspended Provider')
            ->assertDontSee('No Pin Provider');
    }

    public function test_unverified_providers_are_hidden(): void
    {
        $this->makeProvider('Verified Nearby', 23.7465, 90.3760, 6);
        $this->makeProvider('Not Yet Verified', 23.7470, 90.3750, 6, verified: false);

        $this->get(route('providers.index', ['area' => 'Dhanmondi']))
            ->assertSee('Verified Nearby')
            ->assertDontSee('Not Yet Verified');
    }

    public function test_the_distance_shown_is_calculated_from_the_pins(): void
    {
        $this->makeProvider('Mid Mirpur', 23.8069, 90.3687, 10);

        $expected = GeoDistance::label(GeoDistance::km(23.8069, 90.3687, 23.7461, 90.3742));

        $this->get(route('providers.index', ['area' => 'Dhanmondi']))->assertSee($expected.' away');
    }

    public function test_category_filter_keeps_providers_offering_a_service_in_it(): void
    {
        $plumbing = ServiceCategory::factory()->create(['name' => 'Plumbing']);
        $electrical = ServiceCategory::factory()->create(['name' => 'Electrical']);
        $pipeRepair = Service::factory()->for($plumbing, 'category')->create(['name' => 'Pipe repair']);
        $wiring = Service::factory()->for($electrical, 'category')->create(['name' => 'Wiring']);

        $this->makeProvider('The Plumber', 23.7465, 90.3760, 6, [[$pipeRepair, 700]]);
        $this->makeProvider('The Electrician', 23.7470, 90.3750, 6, [[$wiring, 500]]);

        $this->get(route('providers.index', ['area' => 'Dhanmondi', 'category' => $plumbing->id]))
            ->assertSee('The Plumber')
            ->assertDontSee('The Electrician');
    }

    public function test_service_filter_from_the_catalog_keeps_providers_offering_that_service(): void
    {
        $pipeRepair = Service::factory()->create(['name' => 'Pipe repair']);
        $tapFitting = Service::factory()->create(['name' => 'Tap fitting']);

        $this->makeProvider('Pipe Person', 23.7465, 90.3760, 6, [[$pipeRepair, 700]]);
        $this->makeProvider('Tap Person', 23.7470, 90.3750, 6, [[$tapFitting, 300]]);

        $this->get(route('providers.index', ['area' => 'Dhanmondi', 'service' => $pipeRepair->id]))
            ->assertSee('Pipe Person')
            ->assertDontSee('Tap Person');
    }

    public function test_a_map_pin_is_used_instead_of_the_area(): void
    {
        $this->makeProvider('Uttara Local', 23.8740, 90.3990, 5);
        $this->makeProvider('Dhanmondi Local', 23.7465, 90.3760, 5);

        $this->get(route('providers.index', ['area' => 'Dhanmondi', 'lat' => 23.8750, 'lng' => 90.3980]))
            ->assertSee('Uttara Local')
            ->assertDontSee('Dhanmondi Local')
            ->assertSee('your map pin');
    }

    public function test_a_logged_in_customer_starts_from_their_own_area(): void
    {
        $this->makeProvider('Near Dhanmondi', 23.7465, 90.3760, 6);
        $customer = User::factory()->customer()->create(['area' => 'Dhanmondi']);

        $this->actingAs($customer)->get(route('providers.index'))
            ->assertSee('Near Dhanmondi')
            ->assertSee('Book a slot');
    }

    public function test_without_a_location_the_page_asks_for_one(): void
    {
        $this->makeProvider('Near Dhanmondi', 23.7465, 90.3760, 6);

        $this->get(route('providers.index'))
            ->assertOk()
            ->assertSee('Choose your area')
            ->assertDontSee('Near Dhanmondi');
    }

    public function test_an_unknown_area_is_rejected(): void
    {
        $this->get(route('providers.index', ['area' => 'Atlantis']))
            ->assertRedirect(route('providers.index'))
            ->assertSessionHasErrors('area');
    }

    public function test_the_map_shows_rounded_pins_so_exact_locations_stay_private(): void
    {
        $this->makeProvider('Near Dhanmondi', 23.746512, 90.376049, 6);

        $this->get(route('providers.index', ['area' => 'Dhanmondi', 'view' => 'map']))
            ->assertOk()
            ->assertSee('providers-map', false)
            ->assertSee('[23.75,90.38]', false)
            ->assertDontSee('23.746512', false);
    }

    public function test_results_are_paginated(): void
    {
        foreach (range(1, 12) as $i) {
            $this->makeProvider('Provider '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 23.7461 + $i / 1000, 90.3742, 6);
        }

        $this->get(route('providers.index', ['area' => 'Dhanmondi']))
            ->assertSee('12 providers')
            ->assertSee('Provider 10')
            ->assertDontSee('Provider 11');

        $this->get(route('providers.index', ['area' => 'Dhanmondi', 'page' => 2]))
            ->assertSee('Provider 11')
            ->assertSee('Provider 12');
    }
}
