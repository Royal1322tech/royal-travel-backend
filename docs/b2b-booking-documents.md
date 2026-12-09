# B2B branded booking documents

All paths use Bearer Sanctum authentication and the existing bookings.view permission. Ownership matches the invoice contract, including the booking creator and authenticated company. Cross-company and other employee documents return 404.

| GET path | Response |
| --- | --- |
| /api/v1/b2b/bookings/{booking}/invoice | Existing issued invoice JSON in data, plus branding |
| /api/v1/b2b/bookings/{booking}/invoice/download | A4 invoice application/pdf, attachment |
| /api/v1/b2b/bookings/{booking}/voucher | Voucher JSON in data |
| /api/v1/b2b/bookings/{booking}/voucher/download | A4 application/pdf, Voucher-{booking_reference}.pdf |

Branding contains company_name and logo_available. The server resolves the registered logo from the booking company. Clients supply no logo URL, company override or storage path. Downloaded PDFs embed raster bytes. Rebuild the PHP image with GD for PNG/WebP support. Without GD these formats fall back to company text.

Voucher data contains booking_id, booking_no, booking_status, company_name, customer_name, hotel_name, hotel_address, hotel_phone, supplier_reference, hotel_confirmation_reference, check_in, check_out, rooms_count, room_name, board, guests and cancellation. Guests have name, type and room. Missing fields are null. No financial totals or wallet refunds are in voucher data.

Cancellation (changed 2026-12-09) is exactly `{type, is_refundable, free_cancellation_until, message}`; the former `verified` and `timezone` keys were removed. It is evaluated with the stored supplier cost, like GET /cancellation-policy, so `non_refundable` and `partial_refund` are reported. `free_cancellation_until` is a date (`YYYY-MM-DD`, UTC Royal deadline = supplier deadline - 48h) and is set only while that deadline is in the future; otherwise null. `message` is the single customer line used by both the PDF and the confirmation email body:

| Situation | message |
| --- | --- |
| Free cancellation, Royal deadline ahead | Free cancellation until 18 Dec 2026 |
| Non-refundable, or both deadlines passed | This booking is non-refundable. |
| Partial charge, conditional, or Royal deadline passed | Cancellation charges apply. Contact Royal Vacation for details. |
| Policy unverified or missing | Contact Royal Vacation to verify cancellation terms. |

No supplier deadline, penalty, supplier cost, agency price or markup is exposed. The emailed PDF and email body share one computed value; a later download is re-evaluated at that time.

Hotel resolution reuses BookingInvoiceReadService, including supplier HID mapping and cached hotel content. Address and telephone are cache-only optional fields. The existing bookings read summary has no hotel name field, explaining the data gap for clients building a voucher from that summary. Web and Flutter should consume the voucher endpoint or download instead.

Room type and board (added 2026-12-09) are stored at draft time from the verified prebook rate in additive nullable `rt_hotel_booking_details` columns `room_name`, `meal_code`, `meal_name`, `has_breakfast` (migration 2026_12_09_000001; B2B and Admin drafts use the same HotelRoomBoard helper). `room_name` is the stored name; `board` is a Royal label for known RateHawk meal codes (e.g. `nomeal` -> Room only, `half-board` -> Half board), else the supplier meal name, else the code. Bookings drafted earlier keep null and the PDF shows "Not specified". A hotel-issued confirmation number is not fetched yet: `hotel_confirmation_reference` stays null and the PDF shows "Pending hotel confirmation". Supplier reservation reference is separately labelled. No hotel content HTTP lookup occurs during document delivery.

Hotel name (added 2026-12-09): nullable `rt_hotel_booking_details.hotel_name` (migration 2026_12_09_000002) is captured at draft time (B2B and Admin) by `BookingHotelName::capture`: the local catalogue mapping first, then the cached hotel content (English, then Arabic). It never calls RateHawk. The invoice, voucher and customer cancellation email use the stored name first and fall back to the previous lookup (catalogue, then content cache) when it is null (older bookings, or hotels whose content was never loaded). No backfill.

One existing pending confirmation delivery generates both PDFs before sending. Immediate and scheduled confirmations use this same path. Sent historical deliveries are not requeued. Pre-transport failure remains pending for the existing delivery retry command. Ambiguous SMTP results retain manual review.

Invoice numbers, dates, currency and issued totals use the existing invoice records. Customer refund amounts remain null until explicitly recorded. Email and downloads use the same read and render services.

Frontend integration requires replacing locally assembled voucher data with this endpoint and wiring the PDF download. No frontend changes were made. There is no migration or secret configuration for this feature.
