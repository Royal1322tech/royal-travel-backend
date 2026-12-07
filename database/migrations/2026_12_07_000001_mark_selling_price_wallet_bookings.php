<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // NULL preserves the exact pre-release rules for existing and concurrently created legacy drafts.
        DB::statement('ALTER TABLE rt_bookings ADD COLUMN selling_price_wallet boolean');
        DB::statement("ALTER TABLE rt_b2b_finance_entries
            ADD CONSTRAINT rt_wallet_actor_required CHECK (
                actor_id IS NOT NULL OR (type = 'wallet_booking_refund' AND reason LIKE 'Automatic free-cancellation refund %')
            ) NOT VALID,
            ALTER COLUMN actor_id DROP NOT NULL");
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve wallet pricing and system refund attribution. Roll back the application separately.');
    }
};
