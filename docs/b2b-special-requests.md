# B2B booking special requests

Verified against the official RateHawk B2B Start booking process documentation on 2026-12-07. The documented hotel-directed field is user.comment on POST /api/b2b/v3/hotel/order/booking/finish/, with a length of 1–256 characters. The existing RateHawkBookingService validates and maps this field. A successful Finish response establishes supplier acceptance of that payload. Hotel acknowledgment and fulfillment require separate explicit evidence. [Official RateHawk documentation](https://docs.emergingtravel.com/docs/b2b-api/booking/start-booking-process/)

## Create a draft

POST /api/v1/b2b/bookings/draft

Headers require Authorization: Bearer {token}, Content-Type: application/json, Accept: application/json and Idempotency-Key: {16–128 ASCII letters, digits, underscores or hyphens}. The existing permission is hotels.view. Company ownership comes from authenticated context. All original validation, room occupancy and verified review requirements apply.

Complete illustrative request for a prebook review containing one room for two adults follows. Replace review_token with a real, current token from the existing prebook flow.

```json
{
  "review_token": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
  "customer": {
    "first_name": "Mona",
    "last_name": "Hassan",
    "email": "customer@example.test",
    "phone": "+201000000001"
  },
  "contact_email": "contact@example.test",
  "contact_phone": "+201000000002",
  "guests": [
    {
      "first_name": "Mona",
      "last_name": "Hassan",
      "guest_type": "adult",
      "room_index": 0,
      "is_lead": true
    },
    {
      "first_name": "Omar",
      "last_name": "Hassan",
      "guest_type": "adult",
      "room_index": 0,
      "is_lead": false
    }
  ],
  "special_requests": "Quiet room and late arrival around 22:00."
}
```

The existing alternative customer_id may replace customer. Successful creation returns HTTP 201 with the original draft shape. Illustrative IDs and prices follow.

```json
{
  "customer_id": "11111111-1111-4111-8111-111111111111",
  "order_id": "22222222-2222-4222-8222-222222222222",
  "order_no": "ORD-EXAMPLE",
  "booking_id": "33333333-3333-4333-8333-333333333333",
  "booking_no": "HTL-EXAMPLE",
  "status": "draft",
  "currency": "USD",
  "customer_total": "70.00",
  "agency_purchase_price": "50.00",
  "next_step": "confirm",
  "payment_collected": false,
  "supplier_booking_created": false
}
```

### Null, empty and validation behavior

- special_requests is optional. Omission, null, an empty string or whitespace-only text creates no managed request record.
- A nonempty UTF-8 string accepts up to 256 characters, including line breaks. Surrounding whitespace is trimmed. Numeric values, arrays and oversized strings return 422 with errors.special_requests.
- Draft replay with the same idempotency key and same normalized text returns the stored 201 result. Changing the text with the same key returns 409. Empty, null and omitted text preserve the prior idempotency behavior.
- The response to draft creation does not include special request status. Read Booking Details after creation and confirmation.
- Sending status, hotel_confirmed or company overrides cannot change the server-managed lifecycle.

Representative HTTP 422 response for an oversized value follows. Laravel validation messages can vary with locale.

```json
{
  "message": "The special requests field must not be greater than 256 characters.",
  "errors": {
    "special_requests": [
      "The special requests field must not be greater than 256 characters."
    ]
  }
}
```

Arrays and numbers use errors.special_requests with a string-validation message. Existing authentication, permission, review-expiry, pricing and idempotency errors retain their contracts.

## Booking Details

GET /api/v1/b2b/bookings/{booking}

Bearer authentication and the existing bookings.view permission are required. The company is resolved server-side. The endpoint returns bookings owned by that company, including the existing company-wide visibility policy. A cross-company ID returns 404. The list, my-bookings and my-incomplete responses keep their original summary shape.

A complete illustrative HTTP 200 response follows. Timestamps reflect stored database values. Treat supplier_accepted_at as a nullable timestamp rather than relying on a particular fractional-second representation.

```json
{
  "data": {
    "booking_id": "33333333-3333-4333-8333-333333333333",
    "booking_no": "HTL-EXAMPLE",
    "order_no": "ORD-EXAMPLE",
    "service_type": "hotel",
    "status": "confirmed",
    "currency": "USD",
    "customer_total": "70.00",
    "check_in": "2027-01-06",
    "check_out": "2027-01-08",
    "rooms_count": 1,
    "customer": {
      "id": "11111111-1111-4111-8111-111111111111",
      "first_name": "Mona",
      "last_name": "Hassan"
    },
    "created_at": "2026-12-07 14:00:00+00",
    "updated_at": "2026-12-07 14:01:00+00",
    "guests": [
      {
        "first_name": "Mona",
        "last_name": "Hassan",
        "guest_type": "adult",
        "is_lead": true,
        "room_index": 0,
        "age": null,
        "nationality_code": null
      },
      {
        "first_name": "Omar",
        "last_name": "Hassan",
        "guest_type": "adult",
        "is_lead": false,
        "room_index": 0,
        "age": null,
        "nationality_code": null
      }
    ],
    "special_requests": {
      "text": "Quiet room and late arrival around 22:00.",
      "delivery_status": "supplier_accepted",
      "supplier_accepted_at": "2026-12-07 14:01:00+00",
      "hotel_confirmed": false,
      "follow_up": null,
      "disclaimer_en": "Special requests are subject to availability and hotel confirmation.",
      "disclaimer_ar": "الطلبات الخاصة تخضع للتوافر وتأكيد الفندق."
    }
  }
}
```

When no newly managed request exists, the exact new field is "special_requests": null within data. This includes historical rows whose delivery_version remains null.

The following object is the exact special_requests field value for an Operations follow-up. Other Booking Details fields keep the same shape shown above.

```json
{
  "text": "Quiet room and late arrival around 22:00.",
  "delivery_status": "delivery_unknown",
  "supplier_accepted_at": null,
  "hotel_confirmed": false,
  "follow_up": {
    "ticket_id": "44444444-4444-4444-8444-444444444444",
    "status": "open"
  },
  "disclaimer_en": "Special requests are subject to availability and hotel confirmation.",
  "disclaimer_ar": "الطلبات الخاصة تخضع للتوافر وتأكيد الفندق."
}
```

### Delivery and follow-up states

| delivery_status | Meaning |
| --- | --- |
| saved | Text is stored against the draft. Supplier submission has not been claimed. |
| submitted | Finish has been claimed. Supplier acceptance is unverified. |
| supplier_accepted | The documented Finish response accepted the payload containing user.comment. |
| delivery_unknown | A timeout, error or interrupted acceptance persistence requires Operations verification. |
| unsupported | Supplier-comment submission was disabled server-side and an Operations case was created. |

Booking confirmation and request delivery are independent. A confirmed booking can have an unknown or unsupported special request. Current provider integration has no explicit hotel-confirmation evidence, so hotel_confirmed stays false. There is no fulfilled state. Closing a ticket does not establish hotel confirmation. Clients must not turn supplier_accepted into a fulfillment promise.

follow_up is null or contains ticket_id and one of the existing support states below.

| follow_up.status | Meaning |
| --- | --- |
| open | Created for Operations review. |
| in_progress | Staff are handling the case. |
| waiting_for_customer | Staff need customer input. |
| resolved | Staff recorded resolution of the ticket. |
| closed | Ticket handling is closed. |

Internal notification metadata is stored separately. notification_state is null when no notice is queued, pending before a safe send attempt, sending while claimed, sent after transport acknowledgment, or review after an ambiguous send result. These internal states are not added to Booking Details JSON.

## Frontend and Flutter handoff

Collect optional text with a 256-character limit and submit it in the existing draft request. Fetch the exact Booking Details endpoint above to display persisted text, delivery_status and follow_up. Render text as plain text with preserved line breaks and escape it in HTML. Display the appropriate customer disclaimer.

English — Special requests are subject to availability and hotel confirmation.

Arabic — الطلبات الخاصة تخضع للتوافر وتأكيد الفندق.

The current Laravel Admin Booking Details, Account Review and Company Portal already display escaped text and these disclaimers. Customer website and Flutter integration require their own UI changes.

## Migration, scheduler and recovery

Apply 2026_12_07_000002_add_special_request_delivery before the new application and worker code. It extends existing rt_special_requests with nullable delivery metadata, a unique partial index for newly managed requests, an Operations ticket foreign key and an internal notification outbox. Existing rows retain delivery_version null. No backfill or historical submission is performed. Migration rollback is deliberately guarded to preserve delivery and Operations history.

The registered command bookings:follow-up-special-requests runs every minute with withoutOverlapping(15). Keep Laravel's existing scheduler runner and shared production cache/mutex infrastructure operational. Registration was verified with artisan list and schedule:list in the isolated test image.

The command recovers submitted requests older than two minutes and sends internal notices to booking_mail.royal_inbox through existing Royal SMTP. Notices contain a protected admin ticket link. A timeout creates one linked rt_support_tickets case and preserves normal booking reconciliation. Other failed or unsupported comment delivery uses the same follow-up. Finish is never replayed to recover a comment.

Pre-transport mail failures remain pending. A sending claim older than 15 minutes moves to review. After separately verifying non-delivery with the provider, an operator can retry the notice with the special-request UUID.

```sh
php artisan bookings:follow-up-special-requests --retry={special_request_uuid} --verified-not-delivered
```

RATEHAWK_SPECIAL_REQUESTS_ENABLED defaults to true. False routes new requests to Operations while allowing booking confirmation to continue. No new credentials are required.

The existing invoice/voucher attachments and confirmation delivery outbox remain in use. Local automated verification uses mocked RateHawk and captured mail. Live supplier acceptance or hotel fulfillment has not been verified.
