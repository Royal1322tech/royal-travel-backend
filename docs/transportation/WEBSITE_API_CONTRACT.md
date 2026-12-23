# Royal Travel — Transportation Website Onboarding API

**Integration target:** main Royal Travel website (agency or individual car owner).  
**API version:** v1  
**Staging base:** `https://staging-api.royalis.tech/api/v1/transportation` (routes must be deployed first).  
**Current delivery:** backend source patch; not deployed.

## 1. Workflow

1. User selects Individual or Agency, country, and for an individual whether the owner will drive.
2. Fetch options and configured document requirements.
3. Create the transportation application and receive an application ID, number and private Bearer token. Initial state is **draft**, while the provider is **pending**.
4. Add vehicle(s) and driver(s). Individual onboarding supports one vehicle; agency onboarding supports up to ten vehicles and twenty drivers per application (configurable limits).
5. Upload documents to each partner/vehicle/driver subject and create vehicle-driver links.
6. Read the application status and `missing_requirements`. Submit only when `can_submit=true`.
7. The application becomes **pending**, and appears in the existing Admin Dashboard → Transportation → Applications. No separate database, admin approval flow, or customer booking logic is created.
8. The existing admin workflow reviews documents, schedules inspections, and approves/rejects. The website reads the current state from GET application. A request for update unlocks the same application for corrections and resubmission.

The endpoint set does **not** create a Royal B2B company account, authenticate a driver for dispatch, or authorize a payment/booking. Website fleet additions after final approval, login and account recovery are separate subsequent features.

## 2. Headers & authentication

Public: options and application creation only (when enabled).

All application-specific requests must include:

```http
Accept: application/json
Authorization: Bearer rttr_<64 hexadecimal characters>
```

Use `Content-Type: application/json` for JSON writes. For documents, use multipart FormData and let the HTTP client set the multipart boundary. For optional language selection send `X-Locale: ar` or `en`.

The creation response contains the raw token **once**. It is a 256-bit random capability, unique to this website application; it is not a Sanctum or admin token. The database stores a SHA-256 digest and expiry (90 days by default). Prefer a server-side frontend/BFF session, holding the token securely and sending it only when calling the API over HTTPS. If using a browser-only client, avoid persistent web storage for the token; keep it in memory/session handling appropriate to the website's threat model. Never include it in URLs, analytics, console logs or screens. There is no email-based recovery or token rotation in this patch. Losing the token means the applicant cannot resume via API. Do not treat the application ID or application number as an authorization credential.

## 3. Endpoints

All paths below are relative to `/api/v1/transportation`.

| Method | Path | Access | Success |
|---|---|---|---|
| GET | /options?country_code=EG&partner_type=individual | Public | 200 |
| POST | /applications | Public | 201 |
| GET | /applications/{application_id} | Application token | 200 |
| PUT | /applications/{application_id}/partner | Application token, editable | 200 |
| POST | /applications/{application_id}/vehicles | Application token, editable | 201 |
| PUT | /applications/{application_id}/vehicles/{vehicle_id} | Application token, editable | 200 |
| POST | /applications/{application_id}/drivers | Application token, editable | 201 |
| PUT | /applications/{application_id}/drivers/{driver_id} | Application token, editable | 200 |
| POST | /applications/{application_id}/documents | Application token, editable | 201 |
| POST | /applications/{application_id}/assignments | Application token, editable | 201 |
| DELETE | /applications/{application_id}/assignments/{assignment_id} | Application token, editable | 200 |
| POST | /applications/{application_id}/submit | Application token, editable/pending | 200 |

IDs are UUID strings. POST /applications is intentionally separate from the other requests. Do not use the numeric application number as the route identifier. POST /submit can be retried while already pending; it does not create a second application.

## 4. Options

Example: `GET /options?country_code=EG&partner_type=company`.

Response `data` fields:

- `country_code`, `partner_type`, `policy_configured` (boolean)
- `vehicle_categories[]`: `code`, `name_en`, `name_ar` — populate the category dropdown from the actual active database categories.
- `required_documents[]`: `subject_type`, `document_type`, `requires_expiry_date`. These are country-specific approved admin rules plus mandatory vehicle photos.
- `allowed_document_types`: grouped by partner, vehicle, driver.
- `minimum_vehicle_year`, `maximum_vehicle_year`, `max_document_kilobytes`, `document_mime_types`
- `limits`: vehicles, drivers, document_versions, document_bytes_total

If `policy_configured=false`, show registration not available for that country/type; a draft can be created but submit and approval are blocked by the existing workflow. Do not invent required documents or hardcode the sample policy as a legal requirement. An owner-driver can reuse some existing partner identity evidence if the same document type is required on both partner and driver: the server's completeness result is authoritative.

## 5. Register applicant

### Individual — owner drives (example JSON)

```json
{
  "partner_type": "individual",
  "company_name": "Example Owner",
  "email": "owner@example.test",
  "phone": "+201000000001",
  "whatsapp": "+201000000001",
  "country_code": "EG",
  "region": "Cairo",
  "city": "Cairo",
  "address": "Example address",
  "owner_is_driver": true,
  "nationality_code": "EG",
  "date_of_birth": "1985-05-20",
  "identity_type": "national_id",
  "identity_number": "EXAMPLE-IDENTITY"
}
```

Set `owner_is_driver=false` if another person will drive. An individual includes personal identity fields, then a separate assigned driver includes that driver's own details. For an owner-driver, personal identity comes from the owner record; the driver record still requires separate licence and emergency information.

### Agency

```json
{
  "partner_type": "company",
  "company_name": "Example Transport Agency",
  "email": "agency@example.test",
  "phone": "+201000000002",
  "country_code": "EG",
  "region": "Cairo",
  "city": "Cairo",
  "address": "Example agency address",
  "owner_is_driver": false,
  "legal_name": "Example Transport Company",
  "commercial_registration_number": "EXAMPLE-CR",
  "representative_name": "Example Representative",
  "representative_identity_number": "EXAMPLE-REP-ID",
  "trade_name": "Example Agency",
  "tax_registration_number": "EXAMPLE-TAX",
  "transportation_license_number": "EXAMPLE-TRANSPORT-LICENSE"
}
```

Required common fields: partner_type, company_name, email, phone, country_code, region, city, address, owner_is_driver (JSON boolean). Optional common fields: whatsapp, latitude and longitude (both or neither). Individual: nationality_code, date_of_birth (before today), identity_type (national_id/passport), identity_number. Company: legal_name, commercial_registration_number (unique per country), representative_name, representative_identity_number; trade_name, tax_registration_number, transportation_license_number optional. Identity numbers are strings, not numbers. Use uppercase two-letter country codes; server normalizes relevant codes. Extra client status/source/provider IDs are not persisted.

PUT /partner uses the same form. Partner type cannot change. Country cannot change after adding fleet records, and existing owner-driver linkage constrains owner_is_driver changes. Existing encrypted identity fields may be omitted on updates when unchanged. Updating partner data invalidates associated documents as in the admin workflow, so re-upload as needed.

Creation response fields:
```json
{
  "data": {
    "application_id": "<uuid>",
    "application_no": "APP-<server-generated-number>",
    "source": "website",
    "status": "draft",
    "editable": true,
    "can_submit": false,
    "submitted_at": null,
    "updated_at": "<ISO timestamp>",
    "partner": {
      "id": "<provider uuid>",
      "partner_type": "individual",
      "company_name": "Example Owner",
      "country_code": "EG",
      "owner_is_driver": true,
      "status": "pending"
    },
    "vehicles": [],
    "drivers": [],
    "documents": [],
    "assignments": [],
    "missing_requirements": ["Add at least one vehicle."]
  },
  "access_token": "<returned-once>",
  "token_type": "Bearer",
  "token_expires_at": "<ISO timestamp>"
}
```
The above is illustrative; actual missing requirements depend on policy.

## 6. Add vehicle

POST /applications/{id}/vehicles. Sample (choose a real active category code from options; expiry dates must be current at submission time):

```json
{
  "vehicle_class": "<active category code>",
  "brand": "Example Brand",
  "model": "Example Model",
  "manufacturing_year": 2025,
  "color": "black",
  "vin": "EXAMPLEVIN1234567",
  "plate_country_code": "EG",
  "plate_region": "Cairo",
  "plate_number": "EXAMPLE123",
  "seats": 4,
  "luggage_capacity": 2,
  "fuel_type": "petrol",
  "transmission_type": "automatic",
  "air_conditioning": true,
  "ownership_type": "owned",
  "registration_expires_at": "2028-01-01",
  "insurance_expires_at": "2028-01-01",
  "mileage_km": 25000,
  "accessibility_features": ["child_seat"]
}
```

Required fields shown except mileage_km and accessibility_features. Optional: engine_number, mileage_km, last_maintenance_at, accessibility_features (wheelchair_access, child_seat). 
- fuel_type: petrol, diesel, hybrid, electric, cng, other.
- transmission_type: automatic, manual.
- ownership_type: owned, leased, authorized.
- VIN normalized uppercase, 5–50 alphanumeric, unique; plate key normalized by country/region/number, unique.
- Age and AC rules reuse the same existing dashboard policy (currently min year configured 2020; air conditioning is required). Expiry dates must be current; seats 1–100, luggage capacity 0–100.

Response includes `vehicle_id` alongside updated application `data`. The vehicle is pending approval and inactive. PUT /vehicles/{vehicle_id} accepts the same form, invalidating the affected documents and inspection as in admin workflow.

## 7. Add driver

### Owner is also driver

POST /applications/{id}/drivers:
```json
{
  "is_partner_owner": true,
  "driving_license_number": "EXAMPLE-LICENSE",
  "driving_license_type": "private",
  "license_country_code": "EG",
  "license_issued_at": "2025-01-01",
  "license_expires_at": "2028-01-01",
  "experience_years": 5,
  "spoken_languages": ["ar", "en"],
  "emergency_contact_name": "Example Contact",
  "emergency_contact_phone": "+201000000003"
}
```
The server uses the owner name/phone and links that driver to the partner. It intentionally does not duplicate the owner's identity number, address, nationality or birth date into the driver record. Only a designated individual owner-driver can use this option, and only once per provider.

### Another driver (agency or individual hiring a driver)

Use the same fields above with `is_partner_owner: false`, plus:
```json
{
  "full_name": "Example Driver",
  "phone": "+201000000004",
  "nationality_code": "EG",
  "date_of_birth": "1990-01-01",
  "identity_type": "passport",
  "identity_number": "EXAMPLE-DRIVER-ID",
  "address": "Example driver address",
  "email": "driver@example.test",
  "gender": "prefer_not_to_say"
}
```
email and gender are optional. gender supports male/female/other/prefer_not_to_say. Languages: ar/en/fr/de/es/ru/it/other. Expiry date must be current and after issue date; issue date cannot be future. Licence number, licence type, licence country and both dates required regardless of owner relationship. Experience 0–80.

Response includes `driver_id`, pending approval, offline operation state. PUT /drivers/{driver_id} uses same fields and permits retaining unchanged encrypted values.

## 8. Upload documents (multipart/form-data)

POST /applications/{id}/documents:
| Field | Value |
|---|---|
| subject_type | partner, vehicle, driver |
| subject_id | partner ID (optional for partner); vehicle or driver UUID (required for those subjects) |
| document_type | exact returned option code |
| document | JPEG/JPG, PNG, WEBP or PDF file (photos must be images) |
| issued_at | optional YYYY-MM-DD, current or past |
| expires_at | YYYY-MM-DD; required for rules marked requires_expiry_date |

Max per file 10,240 KiB by current config. The website should enforce file limits before upload and show 422 server errors. Total 400 versions and 250 MiB per application by default. Must configure nginx/PHP request size to support intended file size. Files use the existing private local disk with content MIME checks and SHA-256 hashes. Re-upload same subject and document_type to create a new version; the old document is superseded. The response updates document metadata, not a storage path/download URL.

Document codes (actual required subset is loaded from options):
- partner: identity_front, identity_back, profile_photo, criminal_record, commercial_registration, representative_identity_front, representative_identity_back, authorization, tax_certificate, transportation_license, company_logo
- vehicle: registration_front, registration_back, insurance, front_photo, rear_photo, right_photo, left_photo, interior_photo, luggage_space_photo, vin_photo, proof_of_ownership, inspection_report
- driver: driving_license_front, driving_license_back, identity_front, identity_back, profile_photo, medical_fitness, criminal_record

Bank accounts and bank proof are admin-only in this patch.

## 9. Link driver to vehicle

POST /applications/{id}/assignments:
```json
{"vehicle_id":"<vehicle uuid>","driver_id":"<driver uuid>"}
```

Both must belong to exactly this application. Multiple vehicles may link to one driver; an agency can assign multiple drivers to a vehicle. A duplicate pending link is rejected. For a wrong link, DELETE /assignments/{assignment_id} ends the pending link without removing its history. Every vehicle must have at least one pending link to submit. Approved fleet assignments remain controlled by the dashboard.

## 10. Submit; read and render status

POST /applications/{id}/submit with empty JSON body. Server revalidates completeness under a transaction and changes the application to pending. Until then it remains a draft. No external vetting is bypassed, and no dispatch/booking is activated. After submit, editable is false unless admin requests update.

All successful application responses return `data` with the same application snapshot: partner summary, vehicle IDs/brand/model/category/year/approval & operation status, driver IDs/name/owner flag/approval & operation status, document subject/type/status/expiry, assignments (including ended links), missing_requirements and can_submit. Status GET reads live records. Internal decisions, personal identity numbers, licence numbers, VIN/plate, contact data and private evidence URLs are intentionally excluded; the frontend must maintain form fields locally during the session and may ask applicant to re-enter required fields after refresh. Document statuses/missing requirements guide corrections. Decision reasons and internal notes stay admin-only.

| Server status | Website label (EN / AR) | Editable |
|---|---|---|
| draft | Draft / مسودة | yes |
| pending | Pending review / بانتظار المراجعة | no |
| under_review | Under review / قيد المراجعة | no |
| update_required | Update required / مطلوب استكمال البيانات | yes |
| inspection_scheduled | Inspection scheduled / تم تحديد موعد المعاينة | no |
| inspection_failed | Inspection failed / المعاينة لم تجتز المراجعة | no |
| pending_final_approval | Pending final approval / بانتظار الاعتماد النهائي | no |
| approved | Approved / معتمد | no |
| rejected | Rejected / مرفوض | no |
| withdrawn | Withdrawn / مسحوب | no |

Refresh via GET on entry, after each operation and optionally every 30–60 seconds while waiting for review. Do not poll terminal states (approved, rejected, withdrawn). Approval changes vehicle/driver approval_status to approved, but vehicle operation_status remains inactive and driver operation_status remains offline until a separate dispatch implementation enables them.

## 11. Errors / frontend handling

- 401: missing/malformed Bearer capability. Do not automatically create a new application.
- 404: unknown application, expired/wrong token, foreign object. An admin-created application never accepts website credentials.
- 409: application is locked or concurrent unique-key conflict.
- 422: validation failure; standard Laravel JSON `message` and `errors` dictionary. Workflow errors may use `errors.transportation[]` (includes completeness issues). Display fields and allow correction.
- 429: rate limit, respect Retry-After. Registration is 5/hour/IP; upload 20/min/IP; application calls 120/min/IP.
- 503: feature disabled. Keep registration hidden/unavailable.

Only server-calculated state is authoritative. Do not send status, provider_id, source, approval_status, inspection state, operation_status or admin actor IDs in website requests.

## 12. Installation (local/staging first)

Patch is relative to the original backend root. It contains only added/changed files. It excludes .env, .git, vendor, generated cache and existing uploaded documents.

1. Apply the patch to the exact source version supplied. Review file diff; do not overwrite custom changes made since the snapshot.
2. On a local/test environment with PHP 8.2+, dependencies, PostgreSQL and the existing transportation migrations installed:

```bash
php artisan migrate:status
php artisan migrate --path=database/migrations/2026_12_23_000002_add_transportation_website_access.php
php artisan optimize:clear
php artisan route:list --path=api/v1/transportation
```

3. Verify the same migration is applied to the **dedicated royal_test database only** before testing. Set the test database environment explicitly; do not run tests against staging or production.

PowerShell example (local dedicated test credentials must be configured separately):
```powershell
$env:APP_ENV = "testing"
$env:DB_DATABASE = "royal_test"
php artisan migrate --path=database/migrations/2026_12_23_000002_add_transportation_website_access.php
php -l app/Http/Controllers/Api/V1/Transportation/WebsiteOnboardingController.php
php artisan test --filter=WebsiteOnboardingTest
```

4. Run existing dashboard/admin regression tests; confirm the correct requirements and active vehicle categories in Admin → Transportation → Settings. Verify `FRONTEND_URL` CORS origin, proxy headers, HTTPS, persistent private storage shared by API/admin and request-size limits. Agree on anti-abuse controls (CAPTCHA/email ownership check, storage/quota monitoring, retention/recovery plan) before public rollout.
5. When reviewed and tested, enable locally or on staging by changing the existing environment configuration: `TRANSPORTATION_ENABLED=true`. Then clear/rebuild configuration cache. Website registration is deliberately disabled by default; admin dashboard remains independent.

No real server/database was touched. PHP/Composer/PostgreSQL were unavailable in the supplied editing environment, so feature tests are supplied and lint/test commands documented, but neither was run here. Do not deploy to production until those checks pass.
