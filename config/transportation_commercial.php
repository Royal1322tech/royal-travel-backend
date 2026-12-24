<?php
return [
    // Separate from supplier onboarding. Enable after staging QA.
    'enabled' => env('TRANSPORTATION_COMMERCIAL_ENABLED', false),
    'routes_key' => env('GOOGLE_MAPS_ROUTES_API_KEY'),
    'max_vehicles' => 10,
    'max_stops' => 10,
];
