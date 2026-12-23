<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rt_booking_checkout_quotes', function (Blueprint $table): void {
            $table->foreignUuid('booking_id')->primary()->constrained('rt_bookings');
            $table->string('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('wallet_amount_minor');
            $table->decimal('exchange_rate', 24, 12);
            $table->timestampTz('created_at');
        });
        DB::statement("ALTER TABLE rt_booking_checkout_quotes ADD CONSTRAINT rt_checkout_quote_valid CHECK (
            currency IN ('USD', 'EGP', 'SAR') AND amount_minor > 0 AND wallet_amount_minor > 0 AND exchange_rate > 0
            AND amount_minor = round(wallet_amount_minor * exchange_rate)
            AND (currency <> 'USD' OR (exchange_rate = 1 AND amount_minor = wallet_amount_minor))
        )");
    }

    public function down(): void
    {
        // Do not silently discard accepted non-USD payment quotes.
        if (DB::table('rt_booking_checkout_quotes')->where('currency', '!=', 'USD')->exists()) {
            throw new RuntimeException('Cannot remove accepted non-USD checkout quotes.');
        }
        Schema::dropIfExists('rt_booking_checkout_quotes');
    }
};
