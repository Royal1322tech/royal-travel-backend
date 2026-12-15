<?php

return [

    'enabled' => env('FIREBASE_ENABLED', false),

    'project_id' => env('FIREBASE_PROJECT_ID'),

    'credentials' => env('FIREBASE_CREDENTIALS'),

    'messaging' => [

        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',

        'channel_id' => 'royal_account_updates',

        'icon' => 'ic_notification',

        'timeout' => 15,

    ],

];