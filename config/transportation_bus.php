<?php
return [
    'enabled' => env('TRANSPORTATION_BUS_ENABLED', false),
    // Wallet checkout is separately gated; enable only on a verified QA database first.
    'wallet_checkout_enabled' => env('TRANSPORTATION_BUS_WALLET_ENABLED', false),
    'max_buses' => 10,
    'max_stops' => 20,
    'max_seats' => 100,
];
