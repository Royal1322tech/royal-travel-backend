<?php

return [
    // Null preserves existing reconciliation until the partner cut-off is agreed.
    'maximum_seconds' => env('ETG_BOOKING_MAXIMUM_SECONDS'),
    'info_delay_seconds' => (int) env('ETG_ORDER_INFO_DELAY_SECONDS', 60),
    'info_interval_seconds' => (int) env('ETG_ORDER_INFO_INTERVAL_SECONDS', 5),
];
