<?php

namespace App\Support;

/**
 * Straight-line distance between two points on the Earth (F2).
 *
 * Uses the Haversine formula, which treats the Earth as a sphere. Over a city
 * the size of Dhaka the error is well under 1%, which is plenty for "how far
 * away is this provider".
 */
class GeoDistance
{
    public const EARTH_RADIUS_KM = 6371.0;

    /**
     * Distance in kilometres between (lat1, lng1) and (lat2, lng2), all in degrees.
     *
     *   a = sin²(Δlat / 2) + cos(lat1) · cos(lat2) · sin²(Δlng / 2)
     *   d = 2R · atan2(√a, √(1 − a))
     */
    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * How a distance is shown to people: "800 m" under 1 km, otherwise "2.4 km".
     */
    public static function label(float $km): string
    {
        return $km < 1
            ? max(100, (int) (round($km * 10) * 100)).' m'
            : number_format($km, 1).' km';
    }
}
