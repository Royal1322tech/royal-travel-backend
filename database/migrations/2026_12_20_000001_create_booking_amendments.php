<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE rt_booking_amendments (
    id uuid PRIMARY KEY,
    booking_id uuid NOT NULL REFERENCES rt_bookings(id),
    company_id uuid NOT NULL REFERENCES rt_companies(id),
    created_by bigint NOT NULL REFERENCES users(id),
    requested_changes text NOT NULL,
    request_key char(64) NOT NULL,
    status varchar(32) NOT NULL CHECK (status IN ('pending','under_review','awaiting_customer_approval','approved','rejected','cancelled','expired')),
    created_at timestamptz NOT NULL,
    updated_at timestamptz NOT NULL,
    UNIQUE (company_id, created_by, request_key)
);
CREATE UNIQUE INDEX rt_amendment_active_booking ON rt_booking_amendments(booking_id)
WHERE status IN ('pending','under_review','awaiting_customer_approval','approved');
CREATE TABLE rt_booking_amendment_quotes (
    amendment_id uuid NOT NULL REFERENCES rt_booking_amendments(id),
    version integer NOT NULL CHECK (version > 0),
    amount numeric(20,6) NOT NULL CHECK (amount >= 0),
    currency char(3) NOT NULL REFERENCES rt_currencies(code),
    description text NOT NULL,
    source varchar(16) NOT NULL DEFAULT 'manual' CHECK (source = 'manual'),
    expires_at timestamptz NOT NULL,
    created_at timestamptz NOT NULL,
    PRIMARY KEY (amendment_id, version)
);
CREATE TABLE rt_booking_amendment_events (
    id bigserial PRIMARY KEY,
    amendment_id uuid NOT NULL REFERENCES rt_booking_amendments(id),
    actor_user_id bigint REFERENCES users(id),
    actor_type varchar(16) NOT NULL,
    action varchar(32) NOT NULL,
    from_status varchar(32),
    to_status varchar(32) NOT NULL,
    message text,
    quote_version integer,
    created_at timestamptz NOT NULL
);
CREATE INDEX rt_amendment_events_history ON rt_booking_amendment_events(amendment_id,id);
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE rt_booking_amendment_events, rt_booking_amendment_quotes, rt_booking_amendments');
    }
};
