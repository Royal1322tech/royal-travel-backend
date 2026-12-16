<?php

/*
 * Pay later (confirm now, pay before the Royal free-cancellation deadline).
 *
 * The gates only control NEW acceptance and the supplier/Admin commitment of not-yet-confirmed Pay later
 * bookings. Pay, expiry, reconciliation and the document guard never read them: turning a gate off must
 * not strand a booking that Royal has already confirmed unpaid.
 *
 * Expiry alerts use offline.operations_mailbox (ROYAL_BOOKING_EMAIL) with no fallback recipient.
 */
return [
    'ratehawk_enabled' => filter_var(env('DEFERRED_PAYMENT_RATEHAWK_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'offline_enabled' => filter_var(env('DEFERRED_PAYMENT_OFFLINE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
];
