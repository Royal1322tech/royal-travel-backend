<?php

/*
|--------------------------------------------------------------------------
| Curated hotel areas for "Search on map"
|--------------------------------------------------------------------------
| City keys match the destination slugs (RateHawkDestinationService).
| radius_km must be between 0.5 and 10 (serp/geo radius is sent in metres,
| capped at 10000 like the hotel search request). Centres are approximate
| public coordinates of each area.
|
| sandbox_available: the area returns inventory with the RateHawk sandbox key.
| When services.ratehawk.environment is "sandbox" only these areas are offered.
| Evidence (2026-11-29): cached sandbox hotel/info coordinates inside each radius:
| Downtown 27/42, Business Bay 24/42, Deira 4/42, Bur Dubai 4/42, all others 0.
| Cairo is not available in the sandbox.
|
| default_area: preselected in the results map for that city (removable by the user).
*/

return [
    'cities' => [
        'dubai' => [
            'name_en' => 'Dubai',
            'name_ar' => 'دبي',
            'default_area' => 'downtown-dubai',
            'areas' => [
                'downtown-dubai' => ['name_en' => 'Downtown Dubai', 'name_ar' => 'وسط مدينة دبي', 'latitude' => 25.1972, 'longitude' => 55.2744, 'radius_km' => 3.0, 'sandbox_available' => true],
                'business-bay' => ['name_en' => 'Business Bay', 'name_ar' => 'الخليج التجاري', 'latitude' => 25.1850, 'longitude' => 55.2650, 'radius_km' => 2.5, 'sandbox_available' => true],
                'deira' => ['name_en' => 'Deira', 'name_ar' => 'ديرة', 'latitude' => 25.2711, 'longitude' => 55.3075, 'radius_km' => 3.0, 'sandbox_available' => true],
                'bur-dubai' => ['name_en' => 'Bur Dubai', 'name_ar' => 'بر دبي', 'latitude' => 25.2532, 'longitude' => 55.2975, 'radius_km' => 2.5, 'sandbox_available' => true],
                'dubai-marina' => ['name_en' => 'Dubai Marina', 'name_ar' => 'دبي مارينا', 'latitude' => 25.0805, 'longitude' => 55.1403, 'radius_km' => 3.0, 'sandbox_available' => false],
                'jbr' => ['name_en' => 'Jumeirah Beach Residence (JBR)', 'name_ar' => 'جميرا بيتش ريزيدنس', 'latitude' => 25.0782, 'longitude' => 55.1339, 'radius_km' => 1.5, 'sandbox_available' => false],
                'palm-jumeirah' => ['name_en' => 'Palm Jumeirah', 'name_ar' => 'نخلة جميرا', 'latitude' => 25.1124, 'longitude' => 55.1390, 'radius_km' => 4.0, 'sandbox_available' => false],
                'al-barsha' => ['name_en' => 'Al Barsha', 'name_ar' => 'البرشاء', 'latitude' => 25.1130, 'longitude' => 55.2000, 'radius_km' => 3.0, 'sandbox_available' => false],
                'dubai-airport' => ['name_en' => 'Dubai Airport (DXB)', 'name_ar' => 'مطار دبي', 'latitude' => 25.2532, 'longitude' => 55.3657, 'radius_km' => 3.0, 'sandbox_available' => false],
            ],
        ],
        'cairo' => [
            'name_en' => 'Cairo',
            'name_ar' => 'القاهرة',
            'default_area' => 'downtown-cairo',
            'areas' => [
                'nasr-city' => ['name_en' => 'Nasr City', 'name_ar' => 'مدينة نصر', 'latitude' => 30.0566, 'longitude' => 31.3301, 'radius_km' => 5.0, 'sandbox_available' => false],
                'downtown-cairo' => ['name_en' => 'Downtown (Tahrir)', 'name_ar' => 'وسط البلد', 'latitude' => 30.0444, 'longitude' => 31.2357, 'radius_km' => 2.5, 'sandbox_available' => false],
                'zamalek' => ['name_en' => 'Zamalek', 'name_ar' => 'الزمالك', 'latitude' => 30.0609, 'longitude' => 31.2194, 'radius_km' => 1.5, 'sandbox_available' => false],
                'garden-city' => ['name_en' => 'Garden City', 'name_ar' => 'جاردن سيتي', 'latitude' => 30.0360, 'longitude' => 31.2310, 'radius_km' => 1.5, 'sandbox_available' => false],
                'heliopolis' => ['name_en' => 'Heliopolis', 'name_ar' => 'مصر الجديدة', 'latitude' => 30.0911, 'longitude' => 31.3220, 'radius_km' => 4.0, 'sandbox_available' => false],
                'new-cairo' => ['name_en' => 'New Cairo (5th Settlement)', 'name_ar' => 'القاهرة الجديدة (التجمع الخامس)', 'latitude' => 30.0074, 'longitude' => 31.4913, 'radius_km' => 6.0, 'sandbox_available' => false],
                'giza-pyramids' => ['name_en' => 'Giza Pyramids', 'name_ar' => 'أهرامات الجيزة', 'latitude' => 29.9773, 'longitude' => 31.1325, 'radius_km' => 4.0, 'sandbox_available' => false],
                'maadi' => ['name_en' => 'Maadi', 'name_ar' => 'المعادي', 'latitude' => 29.9602, 'longitude' => 31.2569, 'radius_km' => 3.0, 'sandbox_available' => false],
                'cairo-airport' => ['name_en' => 'Cairo Airport (CAI)', 'name_ar' => 'مطار القاهرة', 'latitude' => 30.1219, 'longitude' => 31.4056, 'radius_km' => 3.0, 'sandbox_available' => false],
            ],
        ],
    ],
];
