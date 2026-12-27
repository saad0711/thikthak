<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Service areas
    |--------------------------------------------------------------------------
    |
    | Dhaka areas people can pick, with the approximate latitude/longitude of
    | each area's centre. Service requests store these coordinates so later
    | features (F2 discovery, F18 matching) can measure distances. A map pin
    | picker can replace this list later without changing the database.
    |
    */

    'areas' => [
        'Badda' => [23.7806, 90.4258],
        'Banani' => [23.7937, 90.4066],
        'Bashundhara' => [23.8193, 90.4526],
        'Dhanmondi' => [23.7461, 90.3742],
        'Farmgate' => [23.7570, 90.3897],
        'Gulshan' => [23.7925, 90.4078],
        'Jatrabari' => [23.7104, 90.4348],
        'Khilgaon' => [23.7520, 90.4250],
        'Lalbagh' => [23.7190, 90.3880],
        'Mirpur' => [23.8223, 90.3654],
        'Mohakhali' => [23.7780, 90.4050],
        'Mohammadpur' => [23.7662, 90.3589],
        'Motijheel' => [23.7330, 90.4172],
        'Rampura' => [23.7612, 90.4207],
        'Tejgaon' => [23.7639, 90.3925],
        'Uttara' => [23.8759, 90.3795],
    ],

    /*
    |--------------------------------------------------------------------------
    | Provider verification (F17)
    |--------------------------------------------------------------------------
    |
    | The size limit for each NID photo and the extra document. Phone photos are
    | often 3 to 5 MB. PHP's own upload_max_filesize must be at least this big.
    |
    */

    'verification' => [
        'max_file_kb' => 5120,
    ],

    /*
    |--------------------------------------------------------------------------
    | Service request rules (F4)
    |--------------------------------------------------------------------------
    */

    'requests' => [
        'max_photos' => 5,
        'max_photo_kb' => 2048,
        'max_deadline_days' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Provider discovery (F2)
    |--------------------------------------------------------------------------
    */

    'discovery' => [
        'per_page' => 10,
        // Map pins are rounded to this many decimal places (2 ≈ 1 km), so a
        // provider's exact location stays private, as F13 promises.
        'map_pin_decimals' => 2,
    ],

    /*
    |--------------------------------------------------------------------------
    | Booking rules (F7)
    |--------------------------------------------------------------------------
    */

    'bookings' => [
        // Cancelling is free up to this many hours before the start; later
        // cancellations are flagged. Rescheduling closes at the same point.
        'free_cancellation_hours' => 24,
        // How far ahead a customer can book.
        'max_days_ahead' => 30,
        // How many days the "pick a day" strip shows.
        'day_strip_days' => 14,
    ],

];
