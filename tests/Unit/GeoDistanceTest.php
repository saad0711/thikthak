<?php

namespace Tests\Unit;

use App\Support\GeoDistance;
use PHPUnit\Framework\TestCase;

class GeoDistanceTest extends TestCase
{
    public function test_the_same_point_is_zero_km_away(): void
    {
        $this->assertSame(0.0, GeoDistance::km(23.7461, 90.3742, 23.7461, 90.3742));
    }

    public function test_one_degree_along_a_meridian_or_the_equator_is_about_111_km(): void
    {
        $this->assertEqualsWithDelta(111.19, GeoDistance::km(0, 0, 1, 0), 0.01);
        $this->assertEqualsWithDelta(111.19, GeoDistance::km(0, 0, 0, 1), 0.01);
    }

    public function test_dhanmondi_to_gulshan_is_about_six_km_either_way(): void
    {
        $there = GeoDistance::km(23.7461, 90.3742, 23.7925, 90.4078);
        $back = GeoDistance::km(23.7925, 90.4078, 23.7461, 90.3742);

        $this->assertEqualsWithDelta(6.2, $there, 0.1);
        $this->assertEqualsWithDelta($there, $back, 0.000001);
    }

    public function test_short_distances_are_shown_in_metres_and_longer_ones_in_km(): void
    {
        $this->assertSame('800 m', GeoDistance::label(0.84));
        $this->assertSame('100 m', GeoDistance::label(0.02));
        $this->assertSame('2.3 km', GeoDistance::label(2.34));
        $this->assertSame('12.0 km', GeoDistance::label(12.0));
    }
}
