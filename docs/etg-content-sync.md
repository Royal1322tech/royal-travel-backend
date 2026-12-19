# ETG hotel content synchronization

Synchronization and local-only reads have independent switches. Both default to disabled. With the defaults, search refreshes expired localized cache entries through the existing B2B hotel/info endpoint and keeps its five-card limit on unfiltered pages. Rooms and booking keep their cache-only reads. Content API requests remain confined to the offline command.

## Activation after approval

1. Obtain Content API access for the intended environment. Use a separate database and cache per supplier environment because the existing Royal catalogue mapping uses supplier and HID. Apply the migration and confirm the existing RATEHAWK supplier row.
2. Set `ETG_CONTENT_ENV` to match `RATEHAWK_ENV`. Supply `ETG_CONTENT_KEY_ID` and `ETG_CONTENT_API_KEY` through the secret store.
3. Set `ETG_CONTENT_FILTERS` to an approved JSON object containing a nonempty integer country ID list. Optional filters are kind, star_rating, serp_filter, supplier_type, preferable and top. Set `ETG_CONTENT_LANGUAGES` to a comma-separated subset of Royal's en and ar languages. The sandbox supports en. ETG must advertise the selected list values.
4. Set `ETG_CONTENT_INTERVAL_MS` to an approved minimum gap between requests. Choose batch size, pages per invocation, retry count, maximum IDs per discovery and total translation rows in `config/etg_content.php`. A response is limited to 4 MiB and a stored translation to 512 KiB. Narrow an oversized scope or reduce a content batch. No import truncates a supplier response to advance the watermark.
5. After approval, set `ETG_CONTENT_ENABLED=true`, refresh application configuration, and invoke `php artisan hotels:sync-etg-content`. A page-budget message means the next invocation resumes the same list. Configure `ETG_CONTENT_CRON` only after a UTC cadence is approved and the Laravel scheduler is available. Clearing the cron expression removes the schedule. Disabling the gate also stops manual imports.
6. Keep `ETG_CONTENT_LOCAL_READER_ENABLED=false` throughout initial synchronization. Verify coverage of searchable HIDs and requested languages, including content-dependent filters and hotel details with a cold cache. Then enable this reader flag and refresh application configuration. To roll back the reader, set it to false and refresh configuration. The import checkpoint and schedule are independent of this switch.

Each successful page commits its translations and cursor together. A failed page can be retried with the same scope. A completed cycle uses its discovery start time with a one-second overlap as the next updated_since. Changing the environment, key ID, filter scope or language set starts a separate checkpoint. Previously imported hotels stay in the catalogue. Long supplier cooldowns defer further requests across invocations.

[ETG integration guide](https://docs.emergingtravel.com/docs/integration-guide/) · [ETG integration requirements](https://docs.emergingtravel.com/docs/integration-requirements/)
