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
        // If the job hasn't started this long after its booked time, the customer can cancel for free.
        'no_show_minutes' => 30,
        // How far ahead a customer can book.
        'max_days_ahead' => 30,
        // How many days the "pick a day" strip shows.
        'day_strip_days' => 14,
    ],

    /*
    |--------------------------------------------------------------------------
    | Instant service booking (F6)
    |--------------------------------------------------------------------------
    |
    | An urgent job goes to a small batch of the best-matched online providers
    | nearby. Each batch has `offer_minutes` to accept; then the next batch is
    | tried, and once nobody is left inside the current search radius, the
    | radius widens to the next step. F18 Smart Matching can replace the
    | simple distance/reliability weights.
    |
    */

    'instant' => [
        'batch_size' => 3,
        'offer_minutes' => 2,
        'radius_steps_km' => [3, 6, 10, 15],
        // The booking starts this long after a provider accepts (travel time).
        'arrival_minutes' => 45,
        'weights' => ['distance' => 0.7, 'reliability' => 0.3],
    ],

    /*
    |--------------------------------------------------------------------------
    | Payments (F8)
    |--------------------------------------------------------------------------
    |
    | `gateway` picks how online payments run: "sslcommerz" uses the SSLCommerz
    | sandbox (set SSLCOMMERZ_STORE_ID and SSLCOMMERZ_STORE_PASSWORD from a free
    | sandbox account), and "test" uses ThikThak's own test checkout page, which
    | needs no account. "sslcommerz" without credentials falls back to "test".
    |
    */

    'payments' => [
        // The platform's share of every payment, recorded on the payment.
        'commission_percent' => 10,
        'gateway' => env('PAYMENT_GATEWAY', 'test'),
        'sslcommerz' => [
            'store_id' => env('SSLCOMMERZ_STORE_ID'),
            'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
            'base_url' => env('SSLCOMMERZ_BASE_URL', 'https://sandbox.sslcommerz.com'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Smart matching & dispatch engine (F18)
    |--------------------------------------------------------------------------
    */

    'matching' => [
        'default_weights' => [
            'distance_weight' => 0.30,
            'rating_weight' => 0.20,
            'acceptance_weight' => 0.15,
            'response_weight' => 0.15,
            'reliability_weight' => 0.10,
            'workload_weight' => 0.10,
        ],
        // Response times at or above this ceiling receive 0 for the response factor.
        'max_response_seconds' => 3600,
        // Active bookings at or above this count receive 0 for the workload factor.
        'max_workload' => 5,
        'suggestion_limit' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Ratings & reviews (F10)
    |--------------------------------------------------------------------------
    */

    'reviews' => [
        'max_photos' => 5,
        'max_photo_kb' => 5120,
    ],

    /*
    |--------------------------------------------------------------------------
    | Earnings & payouts (F16)
    |--------------------------------------------------------------------------
    |
    | An online payment stays pending for hold_days before it can be withdrawn.
    | The hold is as long as the dispute window, so money isn't paid out while
    | the customer can still complain.
    |
    */

    'payouts' => [
        'minimum' => 500,
        'hold_days' => 7,
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications (F11)
    |--------------------------------------------------------------------------
    |
    | Every event appears in the notification center. Only these key events are
    | also emailed (* matches anything). poll_seconds is how often an open page
    | checks for new ones.
    |
    */

    'notifications' => [
        'email_events' => ['booking.*', 'quotation.*', 'job.completed', 'payment.*', 'payout.*', 'verification.*', 'dispute.*'],
        'poll_seconds' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Dispute & complaint resolution (F19)
    |--------------------------------------------------------------------------
    */

    'disputes' => [
        // Customer or provider may raise a dispute within this many days of the booking.
        'window_days' => 7,
        'max_evidence_files' => 10,
        'max_evidence_kb' => 4096,
        'default_suspension_days' => 7,
    ],

];
