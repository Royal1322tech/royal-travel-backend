<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('rt_b2b_invoice_mail_deliveries')) {
            DB::statement("
                CREATE TABLE rt_b2b_invoice_mail_deliveries (
                    booking_id uuid PRIMARY KEY REFERENCES rt_bookings(id),
                    invoice_id uuid NOT NULL UNIQUE REFERENCES rt_invoices(id),
                    recipient_encrypted text NOT NULL,
                    state varchar(16) NOT NULL
                        CHECK (state IN ('pending','sending','sent','review')),
                    updated_at timestamptz NOT NULL DEFAULT now()
                )
            ");
        }

        if (!Schema::hasTable('rt_b2b_royal_internal_mail_deliveries')) {
            DB::statement("
                CREATE TABLE rt_b2b_royal_internal_mail_deliveries (
                    booking_id uuid PRIMARY KEY REFERENCES rt_bookings(id),
                    state varchar(16) NOT NULL
                        CHECK (state IN ('sending','sent','review')),
                    updated_at timestamptz NOT NULL DEFAULT now()
                )
            ");
        }
    }

    public function down(): void
    {
        // Preserve existing invoice delivery history.
        // These tables may predate this migration.
    }
};
