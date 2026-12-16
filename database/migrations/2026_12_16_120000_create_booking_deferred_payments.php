<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row = the booking was accepted as "pay later". Bookings without a row keep the immediate wallet flow.
        Schema::create('rt_booking_deferred_payments', function (Blueprint $t) {
            $t->foreignUuid('booking_id')->primary()->constrained('rt_bookings');
            // Frozen at acceptance (enforced by trigger below).
            $t->bigInteger('amount_minor');
            $t->char('currency', 3);
            $t->foreignUuid('price_snapshot_id')->constrained('rt_booking_price_snapshots');
            $t->timestampTz('deadline_at', 6);
            $t->timestampTz('supplier_deadline_at', 6);
            $t->timestampTz('policy_verified_at', 6);
            $t->jsonb('policy_evidence');
            $t->char('policy_fingerprint', 64);
            $t->timestampTz('accepted_at', 6);
            $t->foreignId('accepted_by')->constrained('users');
            // Payment obligation.
            $t->string('state', 16)->default('unpaid');
            $t->timestampTz('paid_at', 6)->nullable();
            $t->foreignId('paid_by')->nullable()->constrained('users');
            $t->timestampTz('closed_at', 6)->nullable();
            $t->string('closed_reason', 32)->nullable();
            $t->string('review_reason', 48)->nullable();
            // Unpaid cancellation progress (evidence stays in the source cancellation tables).
            $t->string('release_state', 32)->nullable();
            $t->foreignUuid('cancellation_request_id')->nullable()->constrained('rt_cancellation_requests');
            $t->unsignedInteger('attempts')->default(0);
            $t->timestampTz('next_attempt_at')->nullable();
            $t->timestampTz('last_alert_at')->nullable();
            // Read-only check of the supplier terms after confirmation (RateHawk).
            $t->timestampTz('terms_checked_at')->nullable();
            // Offline stock and hotel release evidence.
            $t->timestampTz('stock_allocated_at')->nullable();
            $t->timestampTz('hotel_released_at')->nullable();
            $t->foreignId('hotel_released_by')->nullable()->constrained('users');
            $t->text('hotel_release_evidence')->nullable();
            $t->timestampsTz();
        });
        DB::statement('ALTER TABLE rt_booking_deferred_payments ADD CHECK (amount_minor > 0)');
        DB::statement("ALTER TABLE rt_booking_deferred_payments ADD CHECK (state IN ('unpaid','paid','expired','void'))");
        DB::statement("ALTER TABLE rt_booking_deferred_payments ADD CHECK ((state = 'paid') = (paid_at IS NOT NULL))");
        DB::statement('ALTER TABLE rt_booking_deferred_payments ADD CHECK (deadline_at <= supplier_deadline_at)');
        DB::statement("CREATE INDEX rt_booking_deferred_due_idx ON rt_booking_deferred_payments (deadline_at, booking_id) WHERE state = 'unpaid'");
        DB::statement("CREATE INDEX rt_booking_deferred_release_idx ON rt_booking_deferred_payments (next_attempt_at, booking_id) WHERE release_state IS NOT NULL AND release_state <> 'completed'");
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION rt_guard_deferred_payment() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Deferred payment history cannot be deleted';
                END IF;
                IF (NEW.booking_id, NEW.amount_minor, NEW.currency, NEW.price_snapshot_id, NEW.deadline_at, NEW.supplier_deadline_at,
                    NEW.policy_verified_at, NEW.policy_evidence, NEW.policy_fingerprint, NEW.accepted_at, NEW.accepted_by)
                    IS DISTINCT FROM
                   (OLD.booking_id, OLD.amount_minor, OLD.currency, OLD.price_snapshot_id, OLD.deadline_at, OLD.supplier_deadline_at,
                    OLD.policy_verified_at, OLD.policy_evidence, OLD.policy_fingerprint, OLD.accepted_at, OLD.accepted_by) THEN
                    RAISE EXCEPTION 'Accepted deferred payment terms are immutable';
                END IF;
                IF OLD.state <> 'unpaid' AND NEW.state <> OLD.state THEN
                    RAISE EXCEPTION 'A closed deferred payment cannot change state';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER rt_booking_deferred_payment_guard BEFORE UPDATE OR DELETE ON rt_booking_deferred_payments
                FOR EACH ROW EXECUTE FUNCTION rt_guard_deferred_payment();
        SQL);

        // Existing outbox, narrowed to keyed booking messages (no other producer uses it today).
        Schema::table('rt_outbox_events', function (Blueprint $t) {
            $t->string('event_key', 160)->nullable()->unique();
            $t->timestampTz('claimed_at')->nullable();
            $t->timestampTz('next_attempt_at')->nullable();
            $t->string('last_error', 120)->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Retain deferred payment obligations and history during application rollback.');
    }
};
