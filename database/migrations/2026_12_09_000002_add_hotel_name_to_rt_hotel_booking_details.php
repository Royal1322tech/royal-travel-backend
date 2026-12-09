<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hotel name captured at draft time, so the cancellation email, invoice and voucher keep the name
 * after the hotel content cache expires. Nullable: older bookings keep null and use the existing lookup.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rt_hotel_booking_details', function (Blueprint $table) {
            $table->string('hotel_name', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rt_hotel_booking_details', function (Blueprint $table) {
            $table->dropColumn('hotel_name');
        });
    }
};
