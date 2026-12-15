# Booking support ticket attachments

Use `POST /api/v1/b2b/bookings/{booking}/tickets` with the existing B2B bearer token, `Accept: application/json`, and `Idempotency-Key` (16–128 ASCII letters, digits, underscores or hyphens). The booking must belong to the authenticated company and requesting user and have previously been confirmed. The existing `bookings.view` permission and rate limits apply.

| Field | Required | Value |
|---|---|---|
| `category` | Yes | Existing category from `GET /api/v1/b2b/tickets/categories`, such as `booking_issue` |
| `subject` | Yes | Text, max 150 characters |
| `description` | Yes | Initial message, max 5,000 characters |
| `attachment` | No | One binary JPEG, PNG, WebP or PDF, up to 5 MiB (5,242,880 bytes) |

Use `multipart/form-data` when attaching a file. Let the browser or Flutter multipart client set the boundary. Send the original JSON body when there is no attachment, or omit `attachment` from the multipart request. The reply endpoint still takes the existing JSON `message` field.

```sh
curl -X POST "$API_BASE/api/v1/b2b/bookings/$BOOKING_ID/tickets" \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -H "Idempotency-Key: $REQUEST_KEY" \
  -F 'category=booking_issue' -F 'subject=Room issue' \
  -F 'description=Please review the attached photo.' -F 'attachment=@room.png'
```

Creation still returns the ticket object with HTTP 201. Existing list and detail responses preserve their envelopes. Each ticket adds `attachment: null` or this object.

```json
{
  "filename": "ticket-attachment.png",
  "mime_type": "image/png",
  "size_bytes": 2048,
  "url": "/api/v1/b2b/tickets/047ba300-68f6-4b71-9e97-fc346525cdb0/attachment"
}
```

The URL is relative to the API origin. Fetch with the same bearer token. Images return `Content-Disposition: inline` and a generated filename. Add `?download=1` to force download. PDFs always return `Content-Disposition: attachment`. Downloads send the validated `Content-Type`, `Cache-Control: private, no-store` and `X-Content-Type-Options: nosniff`. React can fetch into a blob under the existing auth client. Flutter can fetch bytes and preview supported images or save the PDF locally. Storage paths and original filenames remain private.

Retries with the same key require identical form values and file bytes. A replay returns HTTP 200 and the original ticket. Reusing the key with a different payload or file returns 409. Errors include 401 unauthenticated, 403 missing permission or scope, 404 out-of-scope ticket or unavailable attachment, 409 ineligible booking or idempotency conflict, 422 invalid fields including `errors.attachment`, 429 rate limit and 503 attachment storage unavailable. A failed storage write rolls back ticket creation and permits a retry with the same key. Requests exceeding infrastructure body limits may return 413.

Deployment requires the additive `2026_12_15_000001_add_attachment_to_support_tickets` migration and the existing persistent private `local` disk. Admin viewers with `bookings.view` access files via ticket details under `/admin/support-tickets`. Existing PHP and Nginx limits accommodate this upload size.
