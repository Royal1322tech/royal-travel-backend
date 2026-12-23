<?php

return [
    // Do not enable website registration until authorization, validation and private
    // upload/review flows are integrated and tested in the existing backend.
    'enabled' => env('TRANSPORTATION_ENABLED', false),
    'website_token_days' => (int) env('TRANSPORTATION_WEBSITE_TOKEN_DAYS', 90),
    'website_max_individual_vehicles' => 1,
    'website_max_vehicles' => 10,
    'website_max_drivers' => 20,
    'website_max_documents' => 400,
    'website_max_document_bytes' => 262144000, // 250 MiB total including older versions
    'private_disk' => env('TRANSPORTATION_PRIVATE_DISK', 'local'),
    'max_document_kilobytes' => 10240,
    'document_mime_types' => ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],

    // Product proposal, not a legal requirement. Confirm before enabling onboarding.
    'minimum_vehicle_year' => (int) env('TRANSPORTATION_MIN_VEHICLE_YEAR', 2020),
    'country_document_rules' => [
        // Populate rt_transport_document_requirements after country-specific review.
        // Missing rules must block submission/activation, never bypass validation.
    ],
    'vehicle_photo_types' => [
        'front_photo', 'rear_photo', 'right_photo', 'left_photo',
        'interior_photo', 'luggage_space_photo', 'vin_photo',
    ],
];
