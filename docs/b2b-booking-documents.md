# B2B branded booking documents

All paths use Bearer Sanctum authentication and the existing bookings.view permission. Ownership matches the invoice contract, including the booking creator and authenticated company. Cross-company and other employee documents return 404.

| GET path | Response |
| --- | --- |
| /api/v1/b2b/bookings/{booking}/invoice | Existing issued invoice JSON in data, plus branding |
| /api/v1/b2b/bookings/{booking}/invoice/download | A4 invoice application/pdf, attachment |
| /api/v1/b2b/bookings/{booking}/voucher | Voucher JSON in data |
| /api/v1/b2b/bookings/{booking}/voucher/download | A4 application/pdf, Voucher-{booking_reference}.pdf |

Branding contains company_name and logo_available. The server resolves the registered logo from the booking company. Clients supply no logo URL, company override or storage path. Downloaded PDFs embed raster bytes. Rebuild the PHP image with GD for PNG/WebP support. Without GD these formats fall back to company text.

Voucher data contains booking_id, booking_no, booking_status, company_name, customer_name, hotel_name, hotel_address, hotel_phone, supplier_reference, hotel_confirmation_reference, check_in, check_out, rooms_count, room_name, board, guests and cancellation. Guests have name, type and room. Missing fields are null. Cancellation uses the existing public policy with the Royal deadline only and customer-safe terms. No financial totals or wallet refunds are in voucher data.

Hotel resolution reuses BookingInvoiceReadService, including supplier HID mapping and cached hotel content. Address and telephone are cache-only optional fields. The existing bookings read summary has no hotel name field, explaining the data gap for clients building a voucher from that summary. Web and Flutter should consume the voucher endpoint or download instead.

The current confirmation schema does not persist room type, board or a hotel-issued confirmation number. These remain null until an authoritative stored source is added. Supplier reservation reference is separately labelled. No hotel content HTTP lookup occurs during document delivery.

One existing pending confirmation delivery generates both PDFs before sending. Immediate and scheduled confirmations use this same path. Sent historical deliveries are not requeued. Pre-transport failure remains pending for the existing delivery retry command. Ambiguous SMTP results retain manual review.

Invoice numbers, dates, currency and issued totals use the existing invoice records. Customer refund amounts remain null until explicitly recorded. Email and downloads use the same read and render services.

Frontend integration requires replacing locally assembled voucher data with this endpoint and wiring the PDF download. No frontend changes were made. There is no migration or secret configuration for this feature.
