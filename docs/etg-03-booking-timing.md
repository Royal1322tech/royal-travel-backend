# ETG booking timing

Set ETG_BOOKING_MAXIMUM_SECONDS to the ETG-agreed integer number of seconds (minimum 2) to activate the cut-off for newly submitted Finish requests. Its default is unset pending agreement. The deadline is frozen on the supplier attempt before sending Finish. Existing attempts retain their original unbounded reconciliation policy.

The Laravel scheduler must run continuously or invoke schedule:run every minute with sub-minute execution supported. Reconciliation dispatch is checked every second. Supplier calls remain at five-second intervals, except the final request due one second before the frozen cut-off. PostgreSQL serializes Finish and reconciliation across workers. Delayed or interrupted execution performs the final request on recovery. A supplier call already in flight must finish before another can start.

After the final request, an unresolved attempt remains pending with funds held for operational review. The elapsed timer never authorizes failure, confirmation, or settlement. Definitive supplier outcomes settle through existing recovery logic. A supplier book_limit response is final and releases a held reservation exactly once.

ETG_ORDER_INFO_DELAY_SECONDS defaults to 60 seconds after local confirmation, following ETG's recommendation of 1–2 minutes. ETG_ORDER_INFO_INTERVAL_SECONDS defaults to 5 seconds between requests for the same supplier attempt. Eligibility is committed before HTTP, including failed requests. Early requests raise the existing supplier lookup error path and can be retried after eligibility. Tests explicitly override these settings where immediate cancellation fixtures are required.

No deployed configuration is changed. ETG must agree the maximum duration and any partner-specific order/info request limits before activation.

Sources
- https://docs.emergingtravel.com/docs/b2b-api/booking/check-booking-process/#retry-logic
- https://docs.emergingtravel.com/docs/b2b-api/post-booking/retrieve-bookings/
