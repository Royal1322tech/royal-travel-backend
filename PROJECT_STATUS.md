# Project status

## Booking confirmation invoice PDF

- The customer confirmation email attaches the official Dompdf invoice. The invoice API and email share the reader and A4 Blade template. Only customer-facing prices are included.
- The existing after-commit confirmation path covers immediate confirmation and scheduled RateHawk reconciliation. The existing delivery claim prevents duplicates.
- The Laravel scheduler retries pending pre-transport failures after five minutes. Ambiguous SMTP outcomes go to review. After the provider confirms non-delivery, an operator can run `php artisan bookings:deliver-pending-invoices --retry-reviewed=<booking-uuid> --verified-not-delivered`.
- Deployment requires a backend image rebuild using the updated Composer lockfile and the existing Laravel scheduler. No new migration or mail configuration. The change applies to new confirmations and pending deliveries.

- Release verification before merge: 25 focused tests, 326 assertions passed using sandbox supplier mocks and in-memory mail. Staging release approved.
